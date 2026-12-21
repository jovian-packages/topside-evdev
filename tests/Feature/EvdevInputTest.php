<?php

use Psr\Log\AbstractLogger;
use Surface\Input\Input;
use Surface\Input\InputManager;
use Surface\Input\InputServiceProvider;
use Voyager\Config\Repository;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\Core\RenderedInstance;
use Voyager\IOPools\ResourceRegistry;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\GamepadAxis;
use Surface\Contracts\Input\GamepadButton;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\Mail\KeyPressed;
use Surface\Contracts\Input\Mail\KeyReleased;
use Surface\Contracts\Input\Mail\PointerMoved;
use Surface\Contracts\Input\Mail\PointerPressed;
use Surface\Contracts\Input\Mail\PointerScrolled;
use Surface\Contracts\Input\Mail\PointerReleased;
use Surface\Contracts\Input\Mail\GamepadConnected;
use Surface\Contracts\Input\Mail\GamepadDisconnected;
use Surface\Contracts\Input\Mail\GamepadButtonPressed;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Jovian\Input\Evdev\Providers\EvdevServiceProvider;

/*
 * The whole path on devices the test makes with uinput, which only a user who may write /dev/uinput
 * can: root on the test machines, so the file runs under sudo and skips anywhere else. Its keyboards
 * and mouse are real devices of the machine while the test runs, so a desktop session on it hears them
 * too: the window focused there is typed a shifted A and a held W, and the session's pointer moves 10
 * by 5 points, clicks its left button where it lands, and scrolls one notch.
 */

/**
 * A uinput device with the codes named: EV_KEY and EV_REL ones as they are, EV_ABS ones with a range.
 *
 * @param list<string> $keys
 * @param list<string> $relative
 * @param array<string, array{int, int, int}> $axes by code: minimum, maximum, flat
 */
function evdevMake(string $name, array $keys, array $relative = [], array $axes = []): array
{
    $dev = libevdev_new();
    libevdev_set_name($dev, $name);
    $type = fn (string $t) => libevdev_event_type_from_name($t);

    foreach($keys as $key)
    {
        libevdev_enable_event_code($dev, $type('EV_KEY'), libevdev_event_code_from_name($type('EV_KEY'), $key), null);
    }

    foreach($relative as $rel)
    {
        libevdev_enable_event_code($dev, $type('EV_REL'), libevdev_event_code_from_name($type('EV_REL'), $rel), null);
    }

    foreach($axes as $code => [$minimum, $maximum, $flat])
    {
        $info = new input_absinfo();
        [$info->minimum, $info->maximum, $info->flat] = [$minimum, $maximum, $flat];
        libevdev_enable_event_code($dev, $type('EV_ABS'), libevdev_event_code_from_name($type('EV_ABS'), $code), $info);
    }

    $uinput = null;
    expect(libevdev_uinput_create_from_device($dev, LIBEVDEV_UINPUT_OPEN_MANAGED, $uinput))->toBe(0);

    return [$dev, $uinput];
}

/**
 * Writes events and a report: each as [type, code, value] by name.
 */
function evdevWrite(libevdev_uinput $uinput, array ...$events): void
{
    foreach([...$events, ['EV_SYN', 'SYN_REPORT', 0]] as [$type, $code, $value])
    {
        $t = libevdev_event_type_from_name($type);
        $status = libevdev_uinput_write_event($uinput, $t, libevdev_event_code_from_name($t, $code), $value);
        if ($status !== 0) {
            throw new RuntimeException("Failed to write {$code} to the test device ({$status}).");
        }
    }
}

/**
 * Turns the loop until $done answers true, or five seconds pass.
 */
function evdevUntil(Closure $done): void
{
    $deadline = hrtime(true) + 5_000_000_000;
    test()->loop->until(function () use ($done, $deadline): bool {
        test()->posted = [...test()->posted, ...test()->loop->registry->mail()];

        return $done() || (hrtime(true) > $deadline);
    });
}

/**
 * @return list<object>
 */
function evdevMail(string $class): array
{
    return array_values(array_filter(test()->posted, fn (object $mail): bool => $mail instanceof $class));
}

beforeEach(function () {
    if((PHP_OS_FAMILY != 'Linux') || !is_writable('/dev/uinput'))
    {
        test()->markTestSkipped('uinput devices are made only where /dev/uinput is writable: root on Linux');
    }
});

it('reads a keyboard, a mouse and a game controller the machine has, and one taken away', function () {
    $keyboard = evdevMake('topside test keyboard', ['KEY_A', 'KEY_W', 'KEY_LEFTSHIFT', 'KEY_SPACE']);
    $second = evdevMake('topside test keyboard two', ['KEY_A', 'KEY_W', 'KEY_LEFTSHIFT', 'KEY_SPACE']);
    $mouse = evdevMake('topside test mouse', ['BTN_LEFT', 'BTN_RIGHT'], ['REL_X', 'REL_Y', 'REL_WHEEL', 'REL_WHEEL_HI_RES']);
    $pad = evdevMake('topside test pad', ['BTN_SOUTH', 'BTN_EAST', 'BTN_NORTH', 'BTN_WEST', 'BTN_TL', 'BTN_TR', 'BTN_SELECT', 'BTN_START', 'BTN_MODE', 'BTN_THUMBL', 'BTN_THUMBR'], [], [
        'ABS_X' => [-32768, 32767, 128], 'ABS_Y' => [-32768, 32767, 128], 'ABS_RX' => [-32768, 32767, 128], 'ABS_RY' => [-32768, 32767, 128],
        'ABS_Z' => [0, 255, 0], 'ABS_RZ' => [0, 255, 0], 'ABS_HAT0X' => [-1, 1, 0], 'ABS_HAT0Y' => [-1, 1, 0],
    ]);
    usleep(500_000);

    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository(['input' => ['keyboard' => ['default' => 'evdev'], 'pointer' => ['default' => 'evdev'], 'gamepads' => ['default' => 'evdev']]]));
    $app->registerInstance('log', test()->log = new class extends AbstractLogger {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = (string) $message;
        }
    });
    $registry = new ResourceRegistry();
    $app->registerInstance('event-loop', test()->loop = new EventLoop($registry, new LoopWaiter($registry, new StreamSelectWaiterBackend(), 5_000_000), new GuzzlePromiseEngine()));
    test()->posted = [];
    $app->register(InputServiceProvider::class);
    $app->register(EvdevServiceProvider::class);

    expect(Input::watchMachine())->toBeTrue()
        ->and(Input::open())->toBeTrue()
        ->and($app->make(InputManager::class)->driver('evdev')->textEntry(null, true))->toBeFalse();

    $node = basename(libevdev_uinput_get_devnode($pad[1]));
    $id = "evdev-{$node}";

    // The controller is read as it connects.
    evdevUntil(fn () => evdevMail(GamepadConnected::class) !== []);
    expect(evdevMail(GamepadConnected::class))->toEqual([new GamepadConnected($id, 'topside test pad')]);

    evdevWrite($keyboard[1], ['EV_KEY', 'KEY_LEFTSHIFT', 1], ['EV_KEY', 'KEY_A', 1]);
    evdevWrite($keyboard[1], ['EV_KEY', 'KEY_A', 0], ['EV_KEY', 'KEY_LEFTSHIFT', 0]);
    evdevUntil(fn () => count(evdevMail(KeyReleased::class)) >= 2);

    expect(evdevMail(KeyPressed::class))->toEqual([
        new KeyPressed(null, Key::SHIFT_LEFT, new Modifiers(shift: true), false),
        new KeyPressed(null, Key::KEY_A, new Modifiers(shift: true), false),
    ])->and(evdevMail(KeyReleased::class)[0])->toEqual(new KeyReleased(null, Key::KEY_A, new Modifiers(shift: true)));

    // Two keyboards are one to the machine: W is held while either holds it, its repeats are passed
    // on, and the keyboard unplugged with W still down lets go of it.
    test()->posted = [];
    evdevWrite($keyboard[1], ['EV_KEY', 'KEY_W', 1]);
    evdevUntil(fn () => evdevMail(KeyPressed::class) !== []);
    evdevWrite($second[1], ['EV_KEY', 'KEY_W', 1]);
    evdevWrite($second[1], ['EV_KEY', 'KEY_W', 2]);
    evdevUntil(fn () => count(evdevMail(KeyPressed::class)) >= 2);

    // The first lets go of W while the second holds it; its A after is read in the same turn.
    evdevWrite($keyboard[1], ['EV_KEY', 'KEY_W', 0]);
    evdevWrite($keyboard[1], ['EV_KEY', 'KEY_A', 1]);
    evdevWrite($keyboard[1], ['EV_KEY', 'KEY_A', 0]);
    evdevUntil(fn () => evdevMail(KeyReleased::class) !== []);

    expect(evdevMail(KeyPressed::class))->toEqual([
        new KeyPressed(null, Key::KEY_W, new Modifiers(), false),
        new KeyPressed(null, Key::KEY_W, new Modifiers(), true),
        new KeyPressed(null, Key::KEY_A, new Modifiers(), false),
    ])->and(evdevMail(KeyReleased::class))->toEqual([new KeyReleased(null, Key::KEY_A, new Modifiers())]);

    libevdev_uinput_destroy($second[1]);
    evdevUntil(fn () => count(evdevMail(KeyReleased::class)) >= 2);

    expect(evdevMail(KeyReleased::class)[1])->toEqual(new KeyReleased(null, Key::KEY_W, new Modifiers()))
        ->and(Input::keyboard()->held(Key::KEY_W))->toBeFalse();
    libevdev_free($second[0]);

    // A mouse reports movement, which starts the machine's pointer at the corner. Its wheel turns in
    // halves of a notch, as a smooth wheel reports them with the whole notch between.
    evdevWrite($mouse[1], ['EV_REL', 'REL_X', 10], ['EV_REL', 'REL_Y', 5]);
    evdevWrite($mouse[1], ['EV_KEY', 'BTN_LEFT', 1]);
    evdevWrite($mouse[1], ['EV_KEY', 'BTN_LEFT', 0]);
    evdevWrite($mouse[1], ['EV_REL', 'REL_WHEEL_HI_RES', 60]);
    evdevWrite($mouse[1], ['EV_REL', 'REL_WHEEL', 1], ['EV_REL', 'REL_WHEEL_HI_RES', 60]);
    evdevUntil(fn () => count(evdevMail(PointerScrolled::class)) >= 2);

    expect(evdevMail(PointerMoved::class))->toEqual([new PointerMoved(null, 10.0, 5.0, 10.0, 5.0)])
        ->and(evdevMail(PointerPressed::class))->toEqual([new PointerPressed(null, PointerButton::LEFT, 10.0, 5.0)])
        ->and(evdevMail(PointerReleased::class))->toEqual([new PointerReleased(null, PointerButton::LEFT, 10.0, 5.0)])
        ->and(evdevMail(PointerScrolled::class))->toEqual([new PointerScrolled(null, 0.0, 0.5, false), new PointerScrolled(null, 0.0, 0.5, false)]);

    // Buttons by position, the stick about its middle, the trigger from its minimum, the hat as the dpad.
    evdevWrite($pad[1], ['EV_KEY', 'BTN_SOUTH', 1], ['EV_ABS', 'ABS_X', 32767], ['EV_ABS', 'ABS_RZ', 255], ['EV_ABS', 'ABS_HAT0Y', -1]);
    evdevUntil(fn () => (Input::gamepads()[$id] ?? null)?->pressed(GamepadButton::DPAD_UP) ?? false);

    $snapshot = Input::gamepads()[$id];
    expect($snapshot->pressed(GamepadButton::SOUTH))->toBeTrue()
        ->and($snapshot->axis(GamepadAxis::LEFT_X))->toEqualWithDelta(1.0, 0.001)
        ->and($snapshot->axis(GamepadAxis::RIGHT_TRIGGER))->toBe(1.0)
        ->and($snapshot->axis(GamepadAxis::LEFT_TRIGGER))->toBe(0.0)
        ->and(evdevMail(GamepadButtonPressed::class))->toEqual([new GamepadButtonPressed($id, GamepadButton::SOUTH), new GamepadButtonPressed($id, GamepadButton::DPAD_UP)]);

    // A controller taken away is found gone at the next look, two seconds at most.
    libevdev_uinput_destroy($pad[1]);
    evdevUntil(fn () => evdevMail(GamepadDisconnected::class) !== []);

    expect(evdevMail(GamepadDisconnected::class))->toEqual([new GamepadDisconnected($id, 'topside test pad')]);

    Input::close();

    foreach([$keyboard, $mouse] as [$dev, $uinput])
    {
        libevdev_uinput_destroy($uinput);
        libevdev_free($dev);
    }

    libevdev_free($pad[0]);
});
