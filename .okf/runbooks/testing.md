---
type: Runbook
title: Testing
description: The suite on the seesaw firmware model set up as the Mini Gamepad, a fake bus and IRQ, a real EventLoop; how to run it before seesaw is on Packagist; CI.
tags: [testing, pest, ci]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-21T12:00:00Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
---

# Rule

No hardware. `tests/Support` carries the seesaw package's firmware model (`FakeSeesawChip`), set up by `miniGamepadChip()` as product 5743 on an ATtiny817 with the stick at 512, behind `FakeSeesawOnI2C`, and `FakeIrqPin`, which either wakes a real `EventLoop` through a stream or is sampled (device `ftdi`). Loop tests run until what they expect has happened (`runUntil`, five-second deadline), never for a fixed time; closures that read the mail capture it by reference.

# Running it

In a scratch copy of the working tree (`rsync`, not `git archive`), with each PHP under test: `composer update`, then `vendor/bin/pest --order-by=random`. PHP 8.4, 8.5 and 8.6, each NTS and ZTS. Until `dept-of-scrapyard-robotics/seesaw` 0.12.0 is on Packagist, the scratch copy resolves it from a scratch copy of that repo: `composer config repositories.seesaw '{"type":"path","url":"../seesaw","options":{"symlink":false}}'`. That line goes in the scratch copy only, never in the committed composer.json.

# CI

Same workflow and convention as the seesaw package: branch pushes, pull requests, manual runs; reuse on `main` only for the development branch's successful run at the same commit. It installs from Packagist, so it passes only once seesaw 0.12.0 is published.
