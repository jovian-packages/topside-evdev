# Agent guidance — jovian/topside-evdev

1. **Read [`.okf/index.md`](.okf/index.md) first.** Open only the concepts the change touches.
2. **The contracts are Topside's** (`Surface\Contracts\Input\WatchesKeyboards`, `WatchesPointers`, `ReadsGamepads`, `WakesOnDescriptors`). Ask before assuming a change to them.
3. **libevdev reads the nodes.** A node is opened with ext-posi and handed to libevdev through ext-evdev; libevdev reads the events, keeps the device's state and puts it right after the kernel dropped events. The package never unpacks `input_event` bytes or issues an ioctl itself. A code is asked of libevdev by its name in `linux/input-event-codes.h` (`EvdevCodes`), never written as a number.
4. **Nodes are sorted before they are opened**, by the capabilities sysfs lists: a node of a kind nothing watches is never opened. A pad's buttons are named by position, as the kernel's gamepad codes are.
5. **Dependencies.** Use the declared Surface and Voyager components, ext-evdev and ext-posi. Keep sibling Jovian packages and FFI out of the driver and tests.
6. **Tests.** Follow the [runbook](.okf/runbooks/testing.md) in a disposable copy. Use the actual providers and virtual devices on isolated Linux. The test sends keys and mouse clicks to the host. Avoid physical hardware requirements, machine-specific expectations and performance thresholds.
7. **CI.** Keep three Ubuntu 24.04 jobs for PHP 8.4, 8.5 and 8.6. Preserve the main-branch result check, branch-only pushes and cancellation of superseded runs. Verify both native modules before Composer and under the test user's privileges. Fail on missing uinput, skipped tests or an empty suite.
8. **Leave nothing behind.** No `vendor/`, lock file or scratch file stays in the repo after a run.
9. **House files travel with the code.** A change that alters behaviour updates `README.md`, the `.okf` concept it touches (bump `generated.at`), `.okf/log.md`, and `SECURITY.md` when what the package reads or writes changes.
10. **Version** 0.12.0, the topside line.
