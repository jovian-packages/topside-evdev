# jovian/topside-evdev

Linux's input nodes for Venusian Topside's Input: the `evdev` input driver. It reads the machine's own keyboards, mice and game controllers through libevdev, with no window, display or session, so an application drawing straight to a framebuffer or a panel has its keys, its mouse and its pads.

## Requirements

- Linux, PHP 8.4+.
- [ext-evdev](https://github.com/php-io-extensions/evdev) 0.11 (libevdev 1.13) and [ext-posi](https://github.com/php-io-extensions/posi) 0.11.
- Read access to `/dev/input/event*`: the user in the `input` group (`sudo usermod -aG input $USER`, then log in again). A node the user may not open is logged once, naming the node and the group.

## Install

```bash
composer require jovian/topside-evdev
```

The provider adds `evdev` to topside's `InputManager`. Name it for the devices it reads in `config/input.php`:

```php
'keyboard' => ['default' => 'evdev'],
'pointer' => ['default' => 'evdev'],
'gamepads' => ['default' => 'evdev'],
```

## Usage

Nothing changes in application code:

```php
use Surface\Input\Input;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\GamepadAxis;

Input::watchMachine();                                   // an output with no window

if (Input::keyboard()?->held(Key::KEY_W)) { $this->forward(); }

foreach (Input::gamepads() as $pad) {                     // 'evdev-event4' => a DualSense
    $this->steer($pad->axis(GamepadAxis::LEFT_X));
}
```

With a window, the window's own library reads its keys; naming `evdev` for a device there reads the machine's device, and the window hears it only while it has the focus.

## Behaviour

- **Sorting.** The nodes are listed when a device is first watched and every two seconds after. Each is sorted by the capabilities sysfs lists for it, before it is opened: `KEY_A` makes a keyboard, `REL_X` with `BTN_LEFT` a mouse, `BTN_SOUTH` a game controller. A node of a kind nothing watches is never opened, and one that stops being watched is closed.
- **Reading.** An open node is a stream the event loop wakes on; nothing polls it. libevdev reads its events, and after the kernel dropped some, works out what changed from the device's state and hands that over as events.
- **Keys.** A key is the kernel's code, named by `Key::fromLinux()`: the key's place, whatever the layout. Its modifiers are the ones libevdev holds down on that keyboard. The kernel has no layout, so there is no text.
- **Mouse.** A mouse reports how far it moved, which becomes points one for one; topside starts the machine's pointer at the upper-left corner and holds it inside the bounds the application gives it. `REL_WHEEL` and `REL_HWHEEL` are notches; a wheel that also reports `REL_WHEEL_HI_RES` or `REL_HWHEEL_HI_RES` is read from those, in fractions of a notch. `BTN_SIDE` or `BTN_BACK` is back, `BTN_EXTRA` or `BTN_FORWARD` forward.
- **Several keyboards and mice.** They are one to the machine: a key or button is held while any of them holds it, and let go when the last one lets go.
- **Game controllers.** Read as the state libevdev holds: buttons by position, xpad's X and Y put back where they are; sticks −1 to 1 about their middle, 0 inside the node's own flat; `ABS_Z` and `ABS_RZ` are the triggers when the node has `ABS_RX`; the hat is the dpad. Ids are `evdev-<node>`.
- **Unplugging.** A node gone is closed at its next read, after the keys and buttons it still held are let go; a controller is then reported gone.

## Testing

See [.okf/runbooks/testing.md](.okf/runbooks/testing.md). The test makes its own two keyboards, mouse and controller with uinput. They are real devices of the machine while it runs, so a desktop session there hears them too: its focused window is typed a shifted A and a held W, and its pointer moves, clicks the left button where it lands and scrolls one notch.

## License

MIT. See [LICENSE](LICENSE).
