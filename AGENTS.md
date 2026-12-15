# Agent guidance — jovian/topside-evdev

1. **Read [`.okf/index.md`](.okf/index.md) first.** Open only the concepts the change touches.
2. **The contracts are Topside's** (`Surface\Contracts\Input\WatchesKeyboards`, `WatchesPointers`, `ReadsGamepads`, `WakesOnDescriptors`). Ask before assuming a change to them.
3. **libevdev reads the nodes.** A node is opened with ext-posi and handed to libevdev through ext-evdev; libevdev reads the events, keeps the device's state and puts it right after the kernel dropped events. The package never unpacks `input_event` bytes or issues an ioctl itself. A code is asked of libevdev by its name in `linux/input-event-codes.h` (`EvdevCodes`), never written as a number.
4. **Nodes are sorted before they are opened**, by the capabilities sysfs lists: a node of a kind nothing watches is never opened. A pad's buttons are named by position, as the kernel's gamepad codes are.
5. **Dependencies:** `venusian/topside`, ext-evdev and ext-posi only. Never another jovian package. No FFI.
6. **Tests** make their own devices with uinput, which needs root on the test machines: the feature test runs under `sudo` on fnk and gamingpc and skips anywhere `/dev/uinput` is not writable. Run them as [`.okf/runbooks/testing.md`](.okf/runbooks/testing.md) says: in a workbench, never the repo root.
7. **Leave nothing behind.** No `vendor/`, lock file or scratch file stays in the repo after a run.
8. **House files travel with the code.** A change that alters behaviour updates `README.md`, the `.okf` concept it touches (bump `generated.at`), `.okf/log.md`, and `SECURITY.md` when what the package reads or writes changes.
9. **Version** 0.11.6, the topside line.
