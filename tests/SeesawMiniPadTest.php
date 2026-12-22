<?php

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadAxis;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadEdge;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPadEvent;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPadException;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeIrqPin;
use DeptOfScrapyardRobotics\Seesaw\Enums\SeesawHardwareId;
use DeptOfScrapyardRobotics\Seesaw\SeesawException;

/** Every button pin, 0, 1, 2, 5, 6 and 16, as the GPIO registers take them. */
const BUTTONS = '00010067';

/** One poll's traffic with no IRQ path: the buttons, then X, then Y. */
const POLL = ['w 01 04 ', 'wait 250', 'r 01 04 4', 'w 09 15 ', 'wait 500', 'r 09 15 2', 'w 09 16 ', 'wait 500', 'r 09 16 2'];

it('boots as seesaw\'s begin(), then makes every button an input with its pull-up, in one transaction', function () {
    [$pad, $chip, $bus] = miniPad(boot: false);
    $pad->boot();

    expect($pad->connected())->toBeTrue()
        ->and($chip->resets)->toBe(1)
        ->and($chip->log)->toBe([
            'w 00 7F ff', 'w 00 01 ', 'wait 250', 'r 00 01 1', 'w 00 02 ', 'wait 250', 'r 00 02 4',
            'w 01 03 '.BUTTONS, 'w 01 0B '.BUTTONS, 'w 01 05 '.BUTTONS,
            'w 01 09 '.BUTTONS,
        ])
        ->and($bus->shapes()[3])->toBe('write release write release write');
});

it('turns button interrupts on at boot when configured', function () {
    [$pad, $chip] = miniPad(['button_interrupts' => true], boot: false);
    $pad->boot();

    expect(end($chip->log))->toBe('w 01 08 '.BUTTONS)->and($chip->interrupts)->toBe(0x00010067);
});

it('refuses another seesaw board, and an answer that is no seesaw, before touching a pin', function () {
    $other = miniGamepadChip();
    $other->product = 4991;
    $stranger = miniGamepadChip();
    $stranger->hardware_id = 0x60;

    expect(fn () => miniPad(chip: $other))->toThrow(SeesawException::class, 'Seesaw firmware is product 4991, not 5743')
        ->and(fn () => miniPad(chip: $stranger))->toThrow(SeesawException::class, 'hardware ID reads 0x60')
        ->and(array_filter([...$other->log, ...$stranger->log], fn (string $line): bool => str_starts_with($line, 'w 01')))->toBe([]);
});

it('reads its identity through the seesaw package', function () {
    [$pad] = miniPad();

    expect($pad->hardware_id)->toBe(SeesawHardwareId::ATTINY817)
        ->and($pad->product_id)->toBe(5743)
        ->and($pad->version->date_code)->toBe(0x7A97);
});

it('polls the buttons, then both joystick axes, on their seesaw registers', function () {
    [$pad, $chip] = miniPad();

    expect($pad->poll())->toBe([])->and($chip->log)->toBe(POLL);
});

it('answers each press, hold and release as an event, once', function () {
    [$pad, $chip] = miniPad(['hold_ms' => 30]);
    $chip->press(...pinsOf(GamepadButton::A, GamepadButton::START));
    $pressed = $pad->poll();

    expect(array_map(fn (SeesawMiniPadEvent $event): string => $event->name(), $pressed))->toBe(['seesaw-mini-pad.a.pressed', 'seesaw-mini-pad.start.pressed'])
        ->and($pad->isPressed(GamepadButton::A))->toBeTrue()
        ->and($pad->pressedButtons())->toBe([GamepadButton::A, GamepadButton::START])
        ->and($pad->poll())->toBe([])
        ->and($pad->isPressed(GamepadButton::A))->toBeFalse()
        ->and($pad->isDown(GamepadButton::A))->toBeTrue();

    usleep(35_000);
    $held = $pad->poll();

    expect(array_map(fn (SeesawMiniPadEvent $event): string => $event->name(), $held))->toBe(['seesaw-mini-pad.a.held', 'seesaw-mini-pad.start.held'])
        ->and($held[0]->held_ms)->toBeGreaterThanOrEqual(30)
        ->and($pad->holdingButtons())->toBe([GamepadButton::A, GamepadButton::START])
        ->and($pad->poll())->toBe([]);

    $chip->release(GamepadButton::A->value);
    $released = $pad->poll();

    expect($released)->toHaveCount(1)
        ->and($released[0]->edge)->toBe(GamepadEdge::RELEASED)
        ->and($released[0]->button)->toBe(GamepadButton::A)
        ->and($released[0]->held_ms)->toBeGreaterThanOrEqual($held[0]->held_ms)
        ->and($pad->wasReleased(GamepadButton::A))->toBeTrue()
        ->and($pad->heldMs(GamepadButton::A))->toBe(0)
        ->and($pad->releasedButtons())->toBe([GamepadButton::A]);
});

it('holds at once when hold_ms is 0', function () {
    [$pad, $chip] = miniPad(['hold_ms' => 0]);
    $chip->press(GamepadButton::B->value);

    expect(array_map(fn (SeesawMiniPadEvent $event): GamepadEdge => $event->edge, $pad->poll()))->toBe([GamepadEdge::PRESSED, GamepadEdge::HELD]);
});

it('carries an event through toData() and back', function () {
    $event = new SeesawMiniPadEvent('left', GamepadButton::X, GamepadEdge::HELD, 123_456_789, 512);
    $copy = SeesawMiniPadEvent::fromData($event->toData());

    expect($copy)->toEqual($event)
        ->and($copy->name())->toBe('left.x.held')
        ->and($copy->uuid())->toBe('left.x.held.123456789');
});

it('answers any and all, with no buttons meaning every button', function () {
    [$pad, $chip] = miniPad();
    $chip->press(...pinsOf(GamepadButton::START, GamepadButton::SELECT));
    $pad->poll();

    expect($pad->anyDown())->toBeTrue()
        ->and($pad->anyDown(GamepadButton::A, GamepadButton::B))->toBeFalse()
        ->and($pad->chord(GamepadButton::START, GamepadButton::SELECT))->toBeTrue()
        ->and($pad->allDown())->toBeFalse()
        ->and($pad->anyPressed(GamepadButton::START))->toBeTrue()
        ->and($pad->downButtons())->toBe([GamepadButton::SELECT, GamepadButton::START])
        ->and(array_keys($pad->buttons()))->toBe(['SELECT', 'B', 'Y', 'A', 'X', 'START'])
        ->and($pad->button(GamepadButton::X)->button)->toBe(GamepadButton::X);
});

it('scales the stick to -1 to 1, right +1 and up -1 with the defaults', function () {
    [$pad, $chip] = miniPad();
    $chip->adc = [14 => 0, 15 => 0];
    $pad->poll();

    expect($pad->x())->toBe(1.0)->and($pad->y())->toBe(-1.0)->and($pad->axes())->toBe(['x' => 1.0, 'y' => -1.0]);

    $pad->invert_y = true;
    $pad->invert_x = false;
    $chip->adc = [14 => 1023, 15 => 0];
    $pad->poll();

    expect($pad->axis(GamepadAxis::X))->toBe(1.0)->and($pad->y)->toBe(1.0)->and($pad->readAxisRaw(GamepadAxis::X))->toBe(1023);
});

it('reads the stick near zero at rest', function () {
    [$pad] = miniPad();
    $pad->poll();

    expect(abs($pad->x()))->toBeLessThan(0.01)->and(abs($pad->y()))->toBeLessThan(0.01);
});

it('skips the button read while IRQ is idle, after one priming read that clears the flags', function () {
    $irq = new FakeIrqPin(17);
    [$pad, $chip] = miniPad(['button_interrupts' => true], $irq);
    $chip->press(GamepadButton::Y->value);
    $chip->release(GamepadButton::Y->value);
    $chip->log = [];

    expect($pad->interruptLine())->toBe($irq)
        ->and($pad->poll())->toBe([])
        ->and(array_slice($chip->log, 0, 6))->toBe(['w 01 0A ', 'wait 250', 'r 01 0A 4', 'w 01 04 ', 'wait 250', 'r 01 04 4'])
        ->and($irq->read())->toBeTrue();

    $chip->log = [];
    $pad->poll();

    expect($chip->log)->toBe(array_slice(POLL, 3));
});

it('clears the flags, then reads the buttons, when IRQ falls', function () {
    $irq = new FakeIrqPin(17);
    [$pad, $chip] = miniPad(['button_interrupts' => true], $irq);
    $pad->poll();
    $chip->press(GamepadButton::X->value);
    $chip->log = [];

    expect($irq->read())->toBeFalse()
        ->and(array_map(fn (SeesawMiniPadEvent $event): string => $event->name(), $pad->poll()))->toBe(['seesaw-mini-pad.x.pressed'])
        ->and(array_slice($chip->log, 0, 6))->toBe(['w 01 0A ', 'wait 250', 'r 01 0A 4', 'w 01 04 ', 'wait 250', 'r 01 04 4'])
        ->and($irq->read())->toBeTrue()
        ->and($pad->isDown(GamepadButton::X))->toBeTrue();
});

it('reads the buttons every poll while button interrupts are off, and follows the setting at run time', function () {
    $irq = new FakeIrqPin(17);
    [$pad, $chip] = miniPad(irq: $irq);

    expect($pad->interruptLine())->toBeNull();

    $pad->button_interrupts = true;

    expect($chip->log)->toBe(['w 01 08 '.BUTTONS])
        ->and($pad->button_interrupts)->toBeTrue()
        ->and($pad->interruptLine())->toBe($irq);

    $pad->button_interrupts = false;

    expect(end($chip->log))->toBe('w 01 09 '.BUTTONS)->and($pad->interruptLine())->toBeNull();
});

it('takes its settings by name, and refuses what cannot be set', function () {
    [$pad] = miniPad();
    $pad->hold_ms = 250;

    expect($pad->hold_ms)->toBe(250)
        ->and($pad->reset_wait_ms)->toBe(0)
        ->and(array_keys($pad->settings()))->toBe(['hold_ms', 'invert_x', 'invert_y', 'button_interrupts'])
        ->and(fn () => $pad->hold_ms = -1)->toThrow(SeesawMiniPadException::class, 'hold_ms takes 0 or more; got -1')
        ->and(fn () => $pad->product_id = 1)->toThrow(SeesawMiniPadException::class, "The gamepad's 'product_id' is read from it")
        ->and(fn () => $pad->reset_wait_ms = 1)->toThrow(SeesawMiniPadException::class, 'fixed at boot')
        ->and(fn () => $pad->turbo = true)->toThrow(SeesawMiniPadException::class, "Invalid property 'turbo'")
        ->and(fn () => $pad->turbo)->toThrow(SeesawMiniPadException::class, "Invalid property 'turbo'")
        ->and(fn () => miniPad(['hold_ms' => -5]))->toThrow(SeesawMiniPadException::class, 'hold_ms takes 0 or more');
});

it('throws a seesaw refusal when the bus does not take a read', function () {
    [$pad, $chip] = miniPad();
    $chip->present = false;

    expect(fn () => $pad->poll())->toThrow(SeesawException::class, 'Seesaw read of GPIO register 0x04: the bus did not take it');
});

it('releases IRQ and forgets button state on close, leaving the bus to its driver', function () {
    $irq = new FakeIrqPin(17);
    [$pad, $chip] = miniPad(irq: $irq);
    $chip->press(GamepadButton::A->value);
    $pad->poll();
    $pad->close();

    expect($irq->closed())->toBeTrue()->and($pad->isDown(GamepadButton::A))->toBeFalse();
});
