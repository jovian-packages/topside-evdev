---
type: Module
title: Driver
description: EvdevInput, topside's evdev input driver — nodes sorted by sysfs capabilities, opened with ext-posi and handed to libevdev, woken on by the loop, and read as keys, mouse movement and game controller state.
resource: src/EvdevInput.php
tags: [evdev, libevdev, input, linux]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-15T02:00:00Z }
sources:
  - id: driver
    resource: src/EvdevInput.php
    title: EvdevInput
  - id: node
    resource: src/EvdevNode.php
    title: EvdevNode
  - id: pad
    resource: src/EvdevPad.php
    title: EvdevPad
  - id: codes
    resource: src/EvdevCodes.php
    title: EvdevCodes
---

# The driver

`EvdevInput` implements all four of topside's input contracts: `WatchesKeyboards`, `WatchesPointers`, `ReadsGamepads` and `WakesOnDescriptors`. The provider adds it to `Surface\Input\InputManager` as `evdev` on Linux with ext-evdev and ext-posi loaded.[^driver]

# Nodes

- **Sorted first.** `rescan()` lists `/dev/input/event*` and reads each one's `device/capabilities/{key,rel}` under `/sys/class/input`: `KEY_A` makes a keyboard, `REL_X` with `BTN_LEFT` a mouse, `BTN_SOUTH` a game controller. It opens the nodes of a kind something watches and closes the rest. Input calls it every two seconds; watching or unwatching a device calls it at once.[^driver]
- **Opened.** `EvdevNode::open()`: `posix_open()` read-only and non-blocking, `libevdev_new_from_fd()` on the descriptor, and `posix_fdopen()` for the stream the loop wakes on. A node the user may not open (`EACCES`) is logged once.[^node]
- **Read.** `libevdev_next_event()` until `-EAGAIN`. After `LIBEVDEV_READ_STATUS_SYNC` the changes libevdev works out from the device's state are read with the sync flag, as events, then reading goes on as normal. Any other failure closes the node: it is gone.[^node]
- **Codes by name.** `EvdevCodes` asks libevdev for each type and code by its name in `linux/input-event-codes.h`, once.[^codes]

# What is reported

- **Keys.** `Key::fromLinux()` of the code; 1 down, 0 up, 2 a repeat. Modifiers are the modifier keys libevdev holds down on that keyboard. No text.
- **Mouse.** `REL_X` and `REL_Y` are added up until `SYN_REPORT`, then handed on as one movement; `REL_WHEEL` (positive away from the person) and `REL_HWHEEL` (positive to the right) are notches; `BTN_LEFT`, `RIGHT`, `MIDDLE`, `SIDE` and `EXTRA` are the buttons.
- **Game controllers.** `EvdevPad::snapshot()` reads what libevdev holds: buttons by position, xpad's X and Y put back (its driver sends them by label, measured on venusian-evdev); sticks −1 to 1 about their middle, 0 inside `flat`; `ABS_Z`/`ABS_RZ` the triggers when the node has `ABS_RX`, else the right stick; `BTN_TL2`/`BTN_TR2` full triggers on a pad with no analog ones; the hat the dpad. Ids are `evdev-<node>`, names the device's.[^pad]

[^driver]: EvdevInput
[^node]: EvdevNode
[^pad]: EvdevPad
[^codes]: EvdevCodes
