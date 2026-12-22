<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad;

use Closure;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Concerns\ConjuresSeesawMiniPad;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadAxis;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\SeesawMiniPadProduct;
use DeptOfScrapyardRobotics\Seesaw\Breakouts\SeesawPins;
use DeptOfScrapyardRobotics\Seesaw\Breakouts\SeesawVersion;
use DeptOfScrapyardRobotics\Seesaw\Enums\SeesawHardwareId;
use DeptOfScrapyardRobotics\Seesaw\Enums\SeesawPinMode;
use DeptOfScrapyardRobotics\Seesaw\Seesaw;
use DeptOfScrapyardRobotics\Seesaw\SeesawException;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Actuator;
use GeneralPurposeIO\IntegratedCircuits\Bootable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Adafruit Mini I2C STEMMA QT Gamepad (product 5743): six buttons and a two-axis joystick on seesaw firmware, which
 * dept-of-scrapyard-robotics/seesaw talks to. A poll reads the buttons and both axes; everything else answers from
 * the last poll.
 */
class SeesawMiniPad extends Bootable implements Actuator
{
    use ConjuresSeesawMiniPad;

    /** @var array<int, GamepadButtonState> by GamepadButton value */
    private array $states = [];

    /** @var array<int, float> by GamepadAxis value */
    private array $axis_values = [];

    /** false until the first poll after boot has read the buttons from the chip */
    private bool $primed = false;

    private ?SeesawMiniPadWatch $watch = null;

    public function __construct(
        protected readonly Seesaw $seesaw,
        protected readonly SeesawMiniPadConfiguration $config = new SeesawMiniPadConfiguration,
        bool $boot_now = false,
    ) {
        foreach (GamepadButton::cases() as $button) {
            $this->states[$button->value] = new GamepadButtonState($button);
        }

        foreach (GamepadAxis::cases() as $axis) {
            $this->axis_values[$axis->value] = 0.0;
        }

        parent::__construct($boot_now);
    }

    public function seesaw(): Seesaw
    {
        return $this->seesaw;
    }

    public function config(): SeesawMiniPadConfiguration
    {
        return $this->config;
    }

    public function connected(): bool
    {
        return $this->hasBooted();
    }

    // --- identity ------------------------------------------------------------------------------------------------

    public function hardwareId(): SeesawHardwareId
    {
        return $this->seesaw->hardwareId();
    }

    public function version(): SeesawVersion
    {
        return $this->seesaw->version();
    }

    public function productId(): int
    {
        return $this->seesaw->productId();
    }

    // --- settings ------------------------------------------------------------------------------------------------

    /**
     * Each setting a gamepad can change at run time, by its configuration key, with its setter. __set() and
     * __get() go through it; reset_wait_ms is read only, since it is spent at boot.
     *
     * @return array<string, Closure(mixed): void>
     */
    public function settings(): array
    {
        return [
            'hold_ms' => $this->setHoldMs(...),
            'invert_x' => $this->setInvertX(...),
            'invert_y' => $this->setInvertY(...),
            'button_interrupts' => $this->setButtonInterrupts(...),
        ];
    }

    /** @throws SeesawMiniPadException for a negative time */
    public function setHoldMs(int $hold_ms): void
    {
        if ($hold_ms < 0) {
            throw SeesawMiniPadException::negative('hold_ms', $hold_ms);
        }

        $this->config->set('hold_ms', $hold_ms);
    }

    public function setInvertX(bool $invert): void
    {
        $this->config->set('invert_x', $invert);
    }

    public function setInvertY(bool $invert): void
    {
        $this->config->set('invert_y', $invert);
    }

    /** Has seesaw pull IRQ low when a button changes, or stop it. Written to the chip at once, then kept. */
    public function setButtonInterrupts(bool $enabled): void
    {
        $this->seesaw->setPinInterrupts(GamepadButton::pins(), $enabled);
        $this->config->set('button_interrupts', $enabled);
    }

    /** @throws SeesawMiniPadException for a name that is neither a setting nor a reading */
    public function __get(string $name): mixed
    {
        return match ($name) {
            'hardware_id' => $this->hardwareId(),
            'version' => $this->version(),
            'product_id' => $this->productId(),
            'x' => $this->x(),
            'y' => $this->y(),
            'axes' => $this->axes(),
            'hold_ms', 'invert_x', 'invert_y', 'button_interrupts', 'reset_wait_ms' => $this->config->get($name),
            default => throw SeesawMiniPadException::invalidProperty($name, static::class),
        };
    }

    /** @throws SeesawMiniPadException for a name that is not a setting */
    public function __set(string $name, mixed $value): void
    {
        $setter = $this->settings()[$name] ?? null;

        if (is_null($setter)) {
            throw in_array($name, ['hardware_id', 'version', 'product_id', 'x', 'y', 'axes', 'reset_wait_ms'], true)
                ? SeesawMiniPadException::readOnly($name)
                : SeesawMiniPadException::invalidProperty($name, static::class);
        }

        $setter($value);
    }

    // --- polling -------------------------------------------------------------------------------------------------

    /**
     * Reads the buttons and both axes once, and answers what the buttons did. With IRQ wired and button interrupts
     * on, the buttons are read only when IRQ says one changed, or on the first poll after boot.
     *
     * @return list<SeesawMiniPadEvent> each press, release and hold this poll saw, named for the loop it is on
     */
    public function poll(): array
    {
        $levels = $this->readButtons();
        $at_ns = hrtime(true);
        $hold_ms = $this->config->get('hold_ms');
        $source = $this->watch?->name ?? 'seesaw-mini-pad';
        $events = [];

        foreach ($this->states as $state) {
            $down = is_null($levels) ? $state->isDown() : ! $levels->has($state->button->value);

            foreach ($state->update($down, $at_ns, $hold_ms) as $edge) {
                $events[] = new SeesawMiniPadEvent($source, $state->button, $edge, $at_ns, $state->edgeHeldMs($edge, $at_ns));
            }
        }

        foreach (GamepadAxis::cases() as $axis) {
            $this->axis_values[$axis->value] = $this->normalize($this->readAxisRaw($axis), $this->axisInverted($axis));
        }

        return $events;
    }

    /**
     * Puts the gamepad on $loop under $name: a timer polls it every $interval_s, a wired IRQ that can wake the loop
     * wakes it, and every press, release and hold is mailed as <name>.<button>.<edge>.
     */
    public function attach(LoopInterface $loop, string $name = 'seesaw-mini-pad', float $interval_s = 0.01): SeesawMiniPadWatch
    {
        $this->detach();
        $this->watch = new SeesawMiniPadWatch($this, $name, $loop, $interval_s);

        return $this->watch->start();
    }

    public function detach(): void
    {
        $this->watch?->stop();
        $this->watch = null;
    }

    /** IRQ's input when it is wired and button interrupts are on; null means the buttons are read every poll. */
    public function interruptLine(): ?DigitalInTransport
    {
        $line = $this->seesaw->interruptPin();

        return is_null($line) || ! $this->config->get('button_interrupts') ? null : $line;
    }

    /** The 10-bit count of one axis, 0 to 1023, read now; the stick rests near the middle. */
    public function readAxisRaw(GamepadAxis $axis): int
    {
        return $this->seesaw->analogRead($axis->value);
    }

    // --- state from the last poll --------------------------------------------------------------------------------

    public function button(GamepadButton $button): GamepadButtonState
    {
        return $this->states[$button->value];
    }

    /** @return array<string, GamepadButtonState> by button name */
    public function buttons(): array
    {
        $out = [];

        foreach ($this->states as $state) {
            $out[$state->button->name] = $state;
        }

        return $out;
    }

    public function isDown(GamepadButton $button): bool
    {
        return $this->button($button)->isDown();
    }

    public function isPressed(GamepadButton $button): bool
    {
        return $this->button($button)->isPressed();
    }

    public function wasReleased(GamepadButton $button): bool
    {
        return $this->button($button)->wasReleased();
    }

    /** Down for $hold_ms, or for the configured hold_ms when none is given. */
    public function isHolding(GamepadButton $button, ?int $hold_ms = null): bool
    {
        return $this->button($button)->isHolding($hold_ms ?? $this->config->get('hold_ms'));
    }

    public function heldMs(GamepadButton $button): int
    {
        return $this->button($button)->heldMs();
    }

    /** @return list<GamepadButton> */
    public function downButtons(): array
    {
        return $this->filterButtons(fn (GamepadButton $b): bool => $this->isDown($b));
    }

    /** @return list<GamepadButton> */
    public function pressedButtons(): array
    {
        return $this->filterButtons(fn (GamepadButton $b): bool => $this->isPressed($b));
    }

    /** @return list<GamepadButton> */
    public function releasedButtons(): array
    {
        return $this->filterButtons(fn (GamepadButton $b): bool => $this->wasReleased($b));
    }

    /** @return list<GamepadButton> */
    public function holdingButtons(): array
    {
        return $this->filterButtons(fn (GamepadButton $b): bool => $this->isHolding($b));
    }

    /** Any of these down; no buttons means any button. */
    public function anyDown(GamepadButton ...$buttons): bool
    {
        return array_any($buttons ?: GamepadButton::cases(), fn (GamepadButton $b): bool => $this->isDown($b));
    }

    /** All of these down; no buttons means every button. */
    public function allDown(GamepadButton ...$buttons): bool
    {
        return array_all($buttons ?: GamepadButton::cases(), fn (GamepadButton $b): bool => $this->isDown($b));
    }

    public function chord(GamepadButton ...$buttons): bool
    {
        return $this->allDown(...$buttons);
    }

    /** Any of these pressed this poll; no buttons means any button. */
    public function anyPressed(GamepadButton ...$buttons): bool
    {
        return array_any($buttons ?: GamepadButton::cases(), fn (GamepadButton $b): bool => $this->isPressed($b));
    }

    /** -1.0 to 1.0 as of the last poll. */
    public function axis(GamepadAxis $axis): float
    {
        return $this->axis_values[$axis->value];
    }

    public function x(): float
    {
        return $this->axis(GamepadAxis::X);
    }

    public function y(): float
    {
        return $this->axis(GamepadAxis::Y);
    }

    /** @return array{x: float, y: float} */
    public function axes(): array
    {
        return ['x' => $this->x(), 'y' => $this->y()];
    }

    /** Takes the gamepad off its loop, forgets button state and releases IRQ. The bus stays with its driver. */
    public function close(): void
    {
        $this->detach();

        foreach ($this->states as $state) {
            $state->reset();
        }

        $this->seesaw->close();
    }

    /**
     * Adafruit's begin() through the seesaw package (a reset, the wait, the hardware ID, product 5743), then every
     * button an input with its pull-up, in one transaction, and the button interrupts as configured.
     *
     * @throws SeesawException when no Mini Gamepad answers
     */
    protected function _boot(): void
    {
        $this->seesaw->begin(SeesawMiniPadProduct::MINI_GAMEPAD->value, $this->config->get('reset_wait_ms'));
        $this->seesaw->pinModes(GamepadButton::pins(), SeesawPinMode::INPUT_PULLUP);
        $this->setButtonInterrupts($this->config->get('button_interrupts'));

        foreach ($this->states as $state) {
            $state->reset();
        }

        $this->primed = false;
    }

    /**
     * The buttons' levels, or null when IRQ says none changed. A wired line's edges are taken each time, so a line
     * that wakes the loop does not wake it again for an edge already served.
     */
    private function readButtons(): ?SeesawPins
    {
        $line = $this->interruptLine();

        if (! is_null($line)) {
            $edges = $line->pollEdges(false, true);

            if ($this->primed && $edges === [] && $line->read()) {
                return null;
            }

            $this->seesaw->interruptFlags();
        }

        $this->primed = true;

        return $this->seesaw->readPins(GamepadButton::pins());
    }

    private function normalize(int $raw, bool $invert): float
    {
        $value = max(-1.0, min(1.0, ($raw / 1023) * 2.0 - 1.0));

        return $invert ? -$value : $value;
    }

    private function axisInverted(GamepadAxis $axis): bool
    {
        return match ($axis) {
            GamepadAxis::X => $this->config->get('invert_x'),
            GamepadAxis::Y => $this->config->get('invert_y'),
        };
    }

    /** @return list<GamepadButton> */
    private function filterButtons(Closure $keep): array
    {
        return array_values(array_filter(GamepadButton::cases(), $keep));
    }
}
