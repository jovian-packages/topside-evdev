<?php

namespace Jovian\Input\Evdev;

use input_event;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\IOPools\Waiter\Wakes\Readable;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerSink;
use Surface\Contracts\Input\KeyboardSink;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Input\ReadsGamepads;
use Surface\Contracts\Input\WatchesPointers;
use Surface\Contracts\Input\WatchesKeyboards;
use Surface\Contracts\Input\WakesOnDescriptors;
use Surface\Contracts\Windowing\NativeWindow;

/**
 * The machine's own keyboards, mice and game controllers, read from Linux's input nodes through
 * libevdev, with no window, display or session. Each node is sorted by the capabilities sysfs lists
 * before it is opened, so a node of a kind nothing watches is never opened. The loop wakes the driver
 * when a node it has open turns readable; Input has it look for nodes plugged in or taken away every
 * two seconds.
 */
class EvdevInput implements WatchesKeyboards, WatchesPointers, ReadsGamepads, WakesOnDescriptors
{
    /** @var array<string, KeyboardSink> by the watched window's name, '' for the machine */
    protected array $keyboards = [];

    /** @var array<string, PointerSink> by the watched window's name, '' for the machine */
    protected array $pointers = [];

    protected bool $pads = false;

    /** @var array<string, array{node: EvdevNode, kinds: list<string>, pad: ?EvdevPad, dx: float, dy: float}> by node name */
    protected array $open = [];

    /** @var array<string, true> the nodes the user may not open, each logged once */
    protected array $refused = [];

    public function __construct(
        protected FrameworkCore $app,
        protected string $dev = '/dev/input',
        protected string $sysfs = '/sys/class/input',
    ) {}

    public function watchKeyboard(?NativeWindow $window, KeyboardSink $sink): bool
    {
        $this->keyboards[$window?->name() ?? ''] = $sink;
        $this->rescan();

        return true;
    }

    public function unwatchKeyboard(?NativeWindow $window): void
    {
        unset($this->keyboards[$window?->name() ?? '']);
        $this->rescan();
    }

    /**
     * The kernel reports keys and no text: a key's character is the keyboard layout's, which belongs
     * to a display server and is not on the machine's input nodes.
     */
    public function textEntry(?NativeWindow $window, bool $on): bool
    {
        return false;
    }

    public function watchPointer(?NativeWindow $window, PointerSink $sink): bool
    {
        $this->pointers[$window?->name() ?? ''] = $sink;
        $this->rescan();

        return true;
    }

    public function unwatchPointer(?NativeWindow $window): void
    {
        unset($this->pointers[$window?->name() ?? '']);
        $this->rescan();
    }

    public function connect(): bool
    {
        $this->pads = true;
        $this->rescan();

        return true;
    }

    public function disconnect(): void
    {
        $this->pads = false;
        $this->rescan();
    }

    public function snapshots(): array
    {
        $results = [];

        foreach($this->open as $open)
        {
            if($open['pad'])
            {
                $results[] = $open['pad']->snapshot();
            }
        }

        return $results;
    }

    public function wakes(): array
    {
        return array_values(array_map(fn(array $open) => new Readable($open['node']->stream), $this->open));
    }

    public function woke(array $fired): void
    {
        $keys = array_map(fn($wake) => $wake->key(), $fired);

        foreach($this->open as $name => $open)
        {
            if(in_array((new Readable($open['node']->stream))->key(), $keys, true))
            {
                $this->read($name);
            }
        }
    }

    /**
     * Opens each node of a kind something watches that is not open yet, and closes each open one that
     * is gone or of no kind watched any more.
     */
    public function rescan(): void
    {
        // A replugged node's class link points at a new device; a thread-safe PHP resolves paths
        // through its realpath cache, which would keep the old one.
        clearstatcache(true);
        $wanted = [];

        foreach(glob("{$this->dev}/event*") ?: [] as $path)
        {
            $name = basename($path);
            $kinds = array_values(array_filter($this->kinds($name), fn(string $kind): bool => $this->watching($kind)));

            if($kinds !== [])
            {
                $wanted[$name] = $kinds;
            }
        }

        foreach(array_keys($this->open) as $name)
        {
            if(!isset($wanted[$name]))
            {
                $this->drop($name);
            }
        }

        foreach($wanted as $name => $kinds)
        {
            if(!isset($this->open[$name]))
            {
                $this->adopt($name, $kinds);
            }
            else
            {
                $this->open[$name]['kinds'] = $kinds;
                $this->open[$name]['pad'] = in_array('pad', $kinds, true)
                    ? ($this->open[$name]['pad'] ?? new EvdevPad($this->open[$name]['node'], $this->labelledXY($name)))
                    : null;
            }
        }
    }

    /**
     * Lets go of what a node going away still holds down, as its last events, and closes it: a key or
     * button let go after a node is unplugged or no longer watched is never read from it. One still held
     * on another open node stays held.
     */
    protected function drop(string $name): void
    {
        $open = $this->open[$name];

        foreach($open['node']->downCodes() as $code)
        {
            $this->press($name, $code, 0);
        }

        $open['node']->close();
        unset($this->open[$name]);
    }

    /**
     * What a node is, from the capabilities sysfs lists for it: a game controller has BTN_SOUTH, a
     * mouse REL_X and BTN_LEFT, a keyboard KEY_A. One node may be more than one.
     *
     * @return list<string>
     */
    protected function kinds(string $name): array
    {
        $keys = $this->capabilities($name, 'key');
        $relative = $this->capabilities($name, 'rel');
        $kinds = [];

        if($this->hasBit($keys, EvdevCodes::code('EV_KEY', 'KEY_A')))
        {
            $kinds[] = 'keyboard';
        }

        if($this->hasBit($relative, EvdevCodes::code('EV_REL', 'REL_X')) && $this->hasBit($keys, EvdevCodes::code('EV_KEY', 'BTN_LEFT')))
        {
            $kinds[] = 'pointer';
        }

        if($this->hasBit($keys, EvdevCodes::code('EV_KEY', 'BTN_SOUTH')))
        {
            $kinds[] = 'pad';
        }

        return $kinds;
    }

    protected function watching(string $kind): bool
    {
        return match($kind) {
            'keyboard' => $this->keyboards !== [],
            'pointer' => $this->pointers !== [],
            'pad' => $this->pads,
        };
    }

    protected function adopt(string $name, array $kinds): void
    {
        $path = "{$this->dev}/{$name}";
        $node = EvdevNode::open($path);

        if($node)
        {
            unset($this->refused[$name]);
            $this->open[$name] = [
                'node' => $node,
                'kinds' => $kinds,
                'pad' => in_array('pad', $kinds, true) ? new EvdevPad($node, $this->labelledXY($name)) : null,
                'dx' => 0.0,
                'dy' => 0.0,
            ];
        }
        elseif((posi_errno() == EACCES) && !isset($this->refused[$name]))
        {
            $this->refused[$name] = true;
            $this->logFailure("evdev could not open {$path}: permission denied. Read access comes from the 'input' group (the node is crw-rw---- root input).");
        }
    }

    /**
     * Reads what the node queued, and closes it when it is gone. A game controller's events only bring
     * the state libevdev holds up to date, which a snapshot reads.
     */
    protected function read(string $name): void
    {
        $here = $this->open[$name]['node']->read(fn(input_event $event) => $this->take($name, $event));

        if(!$here)
        {
            $this->drop($name);
        }
    }

    protected function take(string $name, input_event $event): void
    {
        $pointer = in_array('pointer', $this->open[$name]['kinds'], true);

        if($event->type == EvdevCodes::type('EV_KEY'))
        {
            $this->press($name, $event->code, $event->value);
        }
        elseif($pointer && ($event->type == EvdevCodes::type('EV_REL')))
        {
            $this->relative($name, $event);
        }
        elseif($pointer && ($event->type == EvdevCodes::type('EV_SYN')) && ($event->code == EvdevCodes::code('EV_SYN', 'SYN_REPORT')))
        {
            // A mouse reports a move as each axis's part and then a report: the move is handed on whole.
            [$dx, $dy] = [$this->open[$name]['dx'], $this->open[$name]['dy']];
            $this->open[$name]['dx'] = $this->open[$name]['dy'] = 0.0;

            foreach(($dx != 0.0) || ($dy != 0.0) ? $this->pointers : [] as $sink)
            {
                $sink->motion($dx, $dy);
            }
        }
    }

    /**
     * A key or button's EV_KEY event, its value 1 going down, 0 coming up and 2 repeating. The machine
     * holds a key while any of its keyboards does, as one keyboard: a second keyboard pressing a key
     * already held, or letting go of it while another still holds it, changes nothing. libevdev has
     * applied the event to this node's state before handing it over, so only the other nodes are asked.
     * Nodes are read one after another, each to its end, so presses on two keyboards come in the order
     * of the turns that read them.
     */
    protected function press(string $name, int $code, int $value): void
    {
        $open = $this->open[$name];
        $key = in_array('keyboard', $open['kinds'], true) ? Key::fromLinux($code) : null;
        $button = in_array('pointer', $open['kinds'], true) ? $this->button($code) : null;

        if($key && (($value == 2) || !$this->heldElsewhere($name, 'keyboard', $code)))
        {
            $modifiers = $this->modifiers($open['node']);

            foreach($this->keyboards as $sink)
            {
                $sink->key($key, $value != 0, $modifiers, $value == 2);
            }
        }
        elseif($button && !$this->heldElsewhere($name, 'pointer', $code))
        {
            foreach($this->pointers as $sink)
            {
                $sink->button($button, $value != 0);
            }
        }
    }

    protected function heldElsewhere(string $name, string $kind, int $code): bool
    {
        return array_any(
            $this->open,
            fn(array $open, string $other): bool => ($other != $name) && in_array($kind, $open['kinds'], true) && $open['node']->down($code),
        );
    }

    /**
     * A mouse's movement in its counts, which become points one for one, and its wheels in notches:
     * REL_WHEEL is positive turned away from the person, REL_HWHEEL positive to the right. A wheel with
     * a finer resolution also reports REL_WHEEL_HI_RES and REL_HWHEEL_HI_RES, 120 to the notch, with the
     * same direction (the kernel's Documentation/input/event-codes.rst); those are read instead, as
     * fractions of a notch, and the whole notches it also reports are passed over.
     */
    protected function relative(string $name, input_event $event): void
    {
        $node = $this->open[$name]['node'];
        $fine = fn(string $code): bool => $node->has('EV_REL', $code);
        $wheel = fn(float $dx, float $dy) => array_map(fn(PointerSink $sink) => $sink->scrolled($dx, $dy, false), $this->pointers);

        match(true) {
            $event->code == EvdevCodes::code('EV_REL', 'REL_X') => $this->open[$name]['dx'] += $event->value,
            $event->code == EvdevCodes::code('EV_REL', 'REL_Y') => $this->open[$name]['dy'] += $event->value,
            ($event->code == EvdevCodes::code('EV_REL', 'REL_WHEEL')) && !$fine('REL_WHEEL_HI_RES') => $wheel(0.0, $event->value),
            ($event->code == EvdevCodes::code('EV_REL', 'REL_HWHEEL')) && !$fine('REL_HWHEEL_HI_RES') => $wheel($event->value, 0.0),
            $event->code == EvdevCodes::code('EV_REL', 'REL_WHEEL_HI_RES') => $wheel(0.0, $event->value / 120),
            $event->code == EvdevCodes::code('EV_REL', 'REL_HWHEEL_HI_RES') => $wheel($event->value / 120, 0.0),
            default => null,
        };
    }

    /**
     * Mice name their thumb buttons either way: BTN_SIDE and BTN_EXTRA, or BTN_BACK and BTN_FORWARD.
     */
    protected function button(int $code): ?PointerButton
    {
        return match($code) {
            EvdevCodes::code('EV_KEY', 'BTN_LEFT') => PointerButton::LEFT,
            EvdevCodes::code('EV_KEY', 'BTN_RIGHT') => PointerButton::RIGHT,
            EvdevCodes::code('EV_KEY', 'BTN_MIDDLE') => PointerButton::MIDDLE,
            EvdevCodes::code('EV_KEY', 'BTN_SIDE'), EvdevCodes::code('EV_KEY', 'BTN_BACK') => PointerButton::BACK,
            EvdevCodes::code('EV_KEY', 'BTN_EXTRA'), EvdevCodes::code('EV_KEY', 'BTN_FORWARD') => PointerButton::FORWARD,
            default => null,
        };
    }

    /**
     * The modifiers held on the keyboard that reported the key, from the state libevdev keeps of it.
     */
    protected function modifiers(EvdevNode $node): Modifiers
    {
        $held = fn(string ...$codes): bool => array_any($codes, fn(string $code): bool => $node->value('EV_KEY', $code) != 0);

        return new Modifiers(
            $held('KEY_LEFTSHIFT', 'KEY_RIGHTSHIFT'),
            $held('KEY_LEFTCTRL', 'KEY_RIGHTCTRL'),
            $held('KEY_LEFTALT', 'KEY_RIGHTALT'),
            $held('KEY_LEFTMETA', 'KEY_RIGHTMETA'),
        );
    }

    /**
     * Drivers that send a pad's X and Y by label rather than by position, measured: xpad.
     */
    protected function labelledXY(string $name): bool
    {
        $driver = realpath("{$this->sysfs}/{$name}/device/device/driver");

        return ($driver !== false) && (basename($driver) == 'xpad');
    }

    protected function capabilities(string $name, string $kind): string
    {
        $file = "{$this->sysfs}/{$name}/device/capabilities/{$kind}";

        return is_readable($file) ? (string) file_get_contents($file) : '';
    }

    /**
     * Whether a sysfs capability bitmap, hex words most significant first, one word per C long, has $bit.
     */
    protected function hasBit(string $words, int $bit): bool
    {
        $words = preg_split('/\s+/', trim($words), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $perWord = PHP_INT_SIZE * 8;
        $word = $words[count($words) - 1 - intdiv($bit, $perWord)] ?? null;
        $results = false;

        // A word of all 64 bits is more than an int holds, so the bit is read from its hex digit.
        if(!is_null($word))
        {
            $within = $bit % $perWord;
            $hex = str_pad($word, intdiv($perWord, 4), '0', STR_PAD_LEFT);
            $results = ((hexdec($hex[strlen($hex) - 1 - intdiv($within, 4)]) >> ($within % 4)) & 1) == 1;
        }

        return $results;
    }

    protected function logFailure(string $message): void
    {
        if($this->app->has('log'))
        {
            $this->app->make('log')->warning($message);
        }
    }
}
