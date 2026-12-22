<?php

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPadEvent;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeIrqPin;

/*
| Each loop runs until what the test expects has happened, with a deadline of seconds, never for a fixed time: a slow
| machine only takes longer.
*/

/** @return list<string> the names of the gamepad's mail */
function names(array $mail): array
{
    return array_map(fn (SeesawMiniPadEvent $event): string => $event->name(), $mail);
}

it('mails each press and release the sampler polls, under the name it was attached with', function () {
    $mail = [];
    $loop = testLoop($mail);
    [$pad, $chip] = miniPad();
    $watch = $pad->attach($loop, 'left', 0.005);
    $loop->at(0.02, fn () => $chip->press(GamepadButton::B->value));
    $loop->at(0.06, fn () => $chip->release(GamepadButton::B->value));
    runUntil($loop, function () use (&$mail): bool {
        return count($mail) >= 2;
    });

    expect(names($mail))->toBe(['left.b.pressed', 'left.b.released'])
        ->and($watch->name)->toBe('left')
        ->and($watch->wakes())->toBe([]);
});

it('mails a button held through attach() at once', function () {
    $mail = [];
    $loop = testLoop($mail);
    [$pad, $chip] = miniPad(['hold_ms' => 10_000]);
    $chip->press(GamepadButton::START->value);
    $pad->attach($loop);
    runUntil($loop, function () use (&$mail): bool {
        return $mail !== [];
    });

    expect(names($mail))->toBe(['seesaw-mini-pad.start.pressed']);
});

it('is woken by a wired IRQ that can wake the loop, before its timer is due', function () {
    $mail = [];
    $loop = testLoop($mail);
    $irq = new FakeIrqPin(17);
    [$pad, $chip] = miniPad(['button_interrupts' => true], $irq);
    $watch = $pad->attach($loop, interval_s: 60.0);
    $loop->at(0.02, fn () => $chip->press(GamepadButton::A->value));
    runUntil($loop, function () use (&$mail): bool {
        return $mail !== [];
    });

    expect(names($mail))->toBe(['seesaw-mini-pad.a.pressed'])
        ->and($watch->wakes())->toHaveCount(1)
        ->and($irq->read())->toBeTrue();
});

it('polls a sampled IRQ, as on an FT232H, on its timer', function () {
    $mail = [];
    $loop = testLoop($mail);
    $irq = new FakeIrqPin(17, wakes_the_loop: false);
    [$pad, $chip] = miniPad(['button_interrupts' => true], $irq);
    $watch = $pad->attach($loop, interval_s: 0.005);
    $loop->at(0.02, fn () => $chip->press(GamepadButton::Y->value));
    runUntil($loop, function () use (&$mail): bool {
        return $mail !== [];
    });

    expect(names($mail))->toBe(['seesaw-mini-pad.y.pressed'])->and($watch->wakes())->toBe([]);
});

it('stops mailing once detached, and attaching again replaces the watch', function () {
    $mail = [];
    $ticks = 0;
    $loop = testLoop($mail);
    [$pad, $chip] = miniPad();
    $pad->attach($loop, 'first');
    $pad->attach($loop, 'second');
    $pad->detach();
    $chip->press(GamepadButton::X->value);
    $loop->every(0.005, function () use (&$ticks): void {
        $ticks++;
    }, 'ticks');
    runUntil($loop, function () use (&$ticks): bool {
        return $ticks >= 5;
    });

    expect($ticks)->toBeGreaterThanOrEqual(5)->and($mail)->toBe([]);
});
