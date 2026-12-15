---
type: Runbook
title: Testing
description: The feature test makes a keyboard, a mouse and a game controller with uinput, which needs root; a workbench with path repositories to topside and the framework; fnk and gamingpc.
resource: tests/
tags: [evdev, pest, uinput]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-15T02:00:00Z }
sources:
  - id: test
    resource: tests/Feature/EvdevInputTest.php
    title: EvdevInputTest
---

# Steps

* `EvdevInputTest` makes its devices with `libevdev_uinput_create_from_device()`: two keyboards, a mouse with a fine wheel, and a controller with sticks, triggers and a hat. It writes to them with `libevdev_uinput_write_event()` and reads the mail and state topside's Input posts. It holds W on both keyboards and unplugs the second with W down, and takes the controller away. The devices are real devices of the machine while the test runs, so a desktop session there hears them: its focused window is typed a shifted A and a held W, and its pointer moves 10 by 5, clicks the left button where it lands and scrolls one notch.[^test]
* CI stops before Pest when the runner has no `/dev/uinput` after `modprobe uinput`, so a suite that would only skip fails instead.
* `/dev/uinput` is root's on the test machines, so the file runs under `sudo` and skips where `/dev/uinput` is not writable, as ext-evdev's own uinput test does.
* Workbench, never the repo root: ship the package, `venusian/topside` and `venusian/framework` in that layout, packed with `COPYFILE_DISABLE=1`; there, a throwaway `composer.run.json` with the `venusian*` and `ext-*` constraints set to `*` and path repositories to the two; `composer install` as the user; then `sudo <zts php> -d memory_limit=256M vendor/bin/pest tests/Feature/EvdevInputTest.php`.
* fnk (Debian trixie, libevdev 1.13.4, PHP 8.4 ZTS at `/usr/local/bin/php`) and gamingpc (Ubuntu 24.04, libevdev 1.13.1, `/opt/php-8.4-zts/bin/php`): 1 passed, 24 assertions, 2026-12-14. As the user it skips.
* After: delete the workbench.

[^test]: EvdevInputTest
