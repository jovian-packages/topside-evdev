# jovian/topside-evdev

Read Linux keyboards, mice and game controllers through libevdev in a [Venusian Topside](https://github.com/VenusianPHP/topside) application. The `evdev` driver works without a window or display server, including on a framebuffer or panel.

## Requirements

- Linux with PHP `~8.4.27 || ^8.5.12`, including PHP 8.6.
- [ext-evdev](https://github.com/php-io-extensions/evdev) and [ext-posi](https://github.com/php-io-extensions/posi) `^0.12.0`, with libevdev 1.13 or newer.
- Read access to the relevant `/dev/input/event*` nodes and their capabilities under `/sys/class/input`. Grant access only to the devices the application should read. See the [security policy](SECURITY.md) before enabling machine-wide input.

## Install

With the [PHP IO Extensions APT repository](https://github.com/php-io-extensions/apt) configured, install both extensions for the PHP build that runs your application. This example uses PHP 8.4 NTS.

```bash
sudo apt install php8.4-evdev php8.4-posi
php --ri evdev
php --ri posi
```

Install the Composer package in your Topside project once the release is available.

```bash
composer require jovian/topside-evdev:^0.12.0
```

## Config

Venusian discovers [EvdevServiceProvider](src/Providers/EvdevServiceProvider.php) through Composer. The provider registers `evdev` with Topside's input manager on Linux when both extensions are loaded. Select only the devices you need in the application's environment.

```dotenv
INPUT_KEYBOARD=evdev
INPUT_POINTER=evdev
INPUT_GAMEPADS=evdev
```

## Usage

In a windowless application, start watching once during setup. Read the state from your update loop as Topside processes events.

```php
use Surface\Input\Input;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\GamepadAxis;

Input::watchMachine();

// In the update loop

if (Input::keyboard()?->held(Key::KEY_W)) { $this->forward(); }

foreach (Input::gamepads() as $pad) {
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

Run the [feature test](tests/Feature/EvdevInputTest.php) on an isolated Linux runner. It creates two keyboards, a mouse and a controller through `/dev/uinput`. **A desktop session can receive the generated keystrokes, pointer movement, click and scroll.** The driver itself only reads input.

The [testing runbook](.okf/runbooks/testing.md) covers the disposable checkout and required device permissions. [CI](.github/workflows/tests.yml) runs on Ubuntu 24.04 with PHP 8.4, 8.5 and 8.6. A missing extension, inaccessible device or skipped suite fails the job.

## License

MIT. See [LICENSE](LICENSE).
