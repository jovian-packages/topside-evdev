---
type: Runbook
title: Testing
description: Test machine input on virtual Linux devices with published Topside dependencies.
resource: tests/
tags: [evdev, pest, uinput]
status: draft
generated: { by: codex, at: 2026-12-21T16:27:16+00:00 }
sources:
  - id: test
    resource: tests/Feature/EvdevInputTest.php
    title: EvdevInputTest
---

# Linux workbench

Use an isolated Linux VM with no interactive desktop. The test types Shift+A and W, moves the pointer, clicks and scrolls. A running desktop can receive these events. The test also creates a virtual controller. No physical input devices are required.

Install the matching 0.12.x evdev and posi extensions for the CLI, including libevdev 1.13 or newer. From the package root, copy only the test inputs. Resolve the published dependencies as your normal user.

```bash
workbench="$(mktemp -d)"
cp -R composer.json src tests "$workbench/"
cd "$workbench"
php --ri posi
php --ri evdev
composer update --prefer-stable --no-interaction --no-progress
```

The test needs write access to `/dev/uinput` and read access to the resulting event nodes. On a disposable VM with root-only devices and trusted code, use the same PHP binary and module search path for the elevated test.

```bash
if [ ! -c /dev/uinput ]; then
    sudo modprobe uinput
    sudo udevadm settle
fi
sudo env "PHP_INI_SCAN_DIR=${PHP_INI_SCAN_DIR:-:}" "$(command -v php)" \
    -d memory_limit=256M vendor/bin/pest --ci --fail-on-skipped --fail-on-empty-test-suite tests
```

The [feature test](../../tests/Feature/EvdevInputTest.php) registers Topside's input provider and the Evdev provider. It checks modifiers, key repeats and release across two keyboards, mouse movement, buttons and high-resolution scrolling, controller state and unplug events. Discard the workbench after the run.

# CI

[tests.yml](../../.github/workflows/tests.yml) builds both extensions on Ubuntu 24.04 for PHP 8.4, 8.5 and 8.6. It verifies module versions before Composer and native functions and writable uinput under sudo. A local skip indicates that the devices were never exercised. CI treats this as a failure.

Each job checks for a successful default-branch push of the exact commit on pushes to main. An uncertain result runs the suite. Tag pushes do not run tests. Pull requests and manual runs always request fresh tests.
