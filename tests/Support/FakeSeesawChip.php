<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support;

/**
 * Seesaw firmware as Adafruit's library talks to it: STATUS, GPIO and ADC registers, by module and function byte.
 * Pins are inputs without pulls at reset. An input with its pull on reads the level BULK_SET or BULK_CLR picked,
 * unless something outside pulls it low: press() does that, as a button to ground does. A change on a pin whose
 * interrupt is on sets its flag and pulls IRQ low until INTFLAG is read. The reset byte restarts the firmware before
 * the acknowledgement, so the write is refused.
 */
final class FakeSeesawChip
{
    public bool $present = true;

    public int $hardware_id = 0x87;

    public int $product = 5743;

    public int $date_code = 0x7A97;

    public int $options = 0x00010203;

    public int $direction = 0;

    public int $pulls = 0;

    public int $outputs = 0;

    public int $interrupts = 0;

    public int $flags = 0;

    /** Pins something outside holds low. */
    public int $grounded = 0;

    /** @var array<int, int> ADC channel → the bytes' value */
    public array $adc = [];

    public int $resets = 0;

    /** @var list<string> each register conversation, as text */
    public array $log = [];

    public ?FakeIrqPin $irq = null;

    public function write(int $module, int $function, string $data): bool
    {
        $this->log[] = sprintf('w %02X %02X %s', $module, $function, bin2hex($data));
        $mask = strlen($data) === 4 ? unpack('N', $data)[1] : 0;
        $before = $this->levels();

        match ([$module, $function]) {
            [0x00, 0x7F] => $this->reset(),
            [0x01, 0x02] => $this->direction |= $mask,
            [0x01, 0x03] => $this->direction &= ~$mask,
            [0x01, 0x05] => $this->outputs |= $mask,
            [0x01, 0x06] => $this->outputs &= ~$mask,
            [0x01, 0x07] => $this->outputs ^= $mask,
            [0x01, 0x08] => $this->interrupts |= $mask,
            [0x01, 0x09] => $this->interrupts &= ~$mask,
            [0x01, 0x0B] => $this->pulls |= $mask,
            [0x01, 0x0C] => $this->pulls &= ~$mask,
            default => null,
        };

        if ([$module, $function] === [0x00, 0x7F]) {
            return false;
        }

        $this->changed($before);

        return true;
    }

    public function read(int $module, int $function, int $length): string
    {
        $this->log[] = sprintf('r %02X %02X %d', $module, $function, $length);

        $bytes = match (true) {
            [$module, $function] === [0x00, 0x01] => chr($this->hardware_id),
            [$module, $function] === [0x00, 0x02] => pack('n2', $this->product, $this->date_code),
            [$module, $function] === [0x00, 0x03] => pack('N', $this->options),
            [$module, $function] === [0x01, 0x04] => pack('N', $this->levels()),
            [$module, $function] === [0x01, 0x0A] => $this->takeFlags(),
            $module === 0x09 && $function >= 0x07 => pack('n', $this->adc[$function - 0x07] ?? 0),
            default => str_repeat("\x00", $length),
        };

        return str_pad(substr($bytes, 0, $length), $length, "\x00");
    }

    public function log(string $line): void
    {
        $this->log[] = $line;
    }

    /** Something outside pulls these pins low. */
    public function press(int ...$pins): void
    {
        $before = $this->levels();

        foreach ($pins as $pin) {
            $this->grounded |= 1 << $pin;
        }

        $this->changed($before);
    }

    public function release(int ...$pins): void
    {
        $before = $this->levels();

        foreach ($pins as $pin) {
            $this->grounded &= ~(1 << $pin);
        }

        $this->changed($before);
    }

    /** Every pin's level: an output's own, a pulled input's pull unless grounded, a floating input low. */
    public function levels(): int
    {
        $outputs = $this->direction & $this->outputs;
        $pulled = ~$this->direction & $this->pulls & $this->outputs & ~$this->grounded;

        return $outputs | $pulled;
    }

    private function changed(int $before): void
    {
        $this->flags |= ($before ^ $this->levels()) & $this->interrupts;
        $this->irq?->drive($this->flags === 0);
    }

    private function takeFlags(): string
    {
        [$flags, $this->flags] = [$this->flags, 0];
        $this->irq?->drive(true);

        return pack('N', $flags);
    }

    private function reset(): void
    {
        $this->resets++;
        [$this->direction, $this->pulls, $this->outputs, $this->interrupts, $this->flags] = [0, 0, 0, 0, 0];
        $this->irq?->drive(true);
    }
}
