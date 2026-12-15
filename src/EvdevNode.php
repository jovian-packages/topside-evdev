<?php

namespace Jovian\Input\Evdev;

use libevdev;
use input_event;
use input_absinfo;

/**
 * One open input node, read through libevdev: the node is opened non-blocking with ext-posi, libevdev
 * is handed its descriptor, and a stream on the same descriptor is what the loop wakes on. libevdev
 * keeps the device's state as its events are read, and puts it right itself after the kernel dropped
 * some.
 */
final class EvdevNode
{
    private bool $open = true;

    /**
     * @param resource $stream
     */
    private function __construct(
        public readonly string $name,
        private readonly int $fd,
        public readonly mixed $stream,
        public readonly libevdev $device,
    ) {}

    /**
     * Opens the node; null with errno kept for posi_errno() when the node cannot be opened, or when
     * libevdev does not take it.
     */
    public static function open(string $path): ?self
    {
        $fd = posix_open($path, O_RDONLY | O_NONBLOCK, 0);
        $results = null;

        if($fd >= 0)
        {
            $device = null;
            $stream = (libevdev_new_from_fd($fd, $device) == 0) ? posix_fdopen($fd, 'r') : false;

            if($device && $stream)
            {
                $results = new self(basename($path), $fd, $stream, $device);
            }
            else
            {
                if($device)
                {
                    libevdev_free($device);
                }

                posix_close($fd);
            }
        }

        return $results;
    }

    /**
     * Hands $each every event queued now, in order. After the kernel dropped events, the changes
     * libevdev works out from the device's state come next, as events. A non-blocking read of an input
     * node fails only when the node is gone or revoked (drivers/input/evdev.c, evdev_read()); libevdev
     * still holds the state the node had, for its owner to let go of before it closes the node.
     *
     * @param callable(input_event): void $each
     * @return bool false once the node is gone
     */
    public function read(callable $each): bool
    {
        $event = new input_event();
        $flags = LIBEVDEV_READ_FLAG_NORMAL;
        $here = $this->open;

        while($here)
        {
            $status = libevdev_next_event($this->device, $flags, $event);

            if($status == LIBEVDEV_READ_STATUS_SUCCESS)
            {
                $each($event);
            }
            elseif($status == LIBEVDEV_READ_STATUS_SYNC)
            {
                $flags = LIBEVDEV_READ_FLAG_SYNC;
                $each($event);
            }
            elseif(($status == -EAGAIN) && ($flags == LIBEVDEV_READ_FLAG_SYNC))
            {
                // The changes are done; anything queued after them is read as it came.
                $flags = LIBEVDEV_READ_FLAG_NORMAL;
            }
            elseif($status == -EAGAIN)
            {
                break;
            }
            else
            {
                $here = false;
            }
        }

        return $here;
    }

    /**
     * Whether libevdev holds the key or button with this EV_KEY code as down.
     */
    public function down(int $code): bool
    {
        return libevdev_get_event_value($this->device, EvdevCodes::type('EV_KEY'), $code) != 0;
    }

    /**
     * @return list<int> the EV_KEY codes libevdev holds as down, lowest first
     */
    public function downCodes(): array
    {
        $type = EvdevCodes::type('EV_KEY');

        return array_values(array_filter(
            range(0, libevdev_event_type_get_max($type)),
            fn(int $code): bool => libevdev_get_event_value($this->device, $type, $code) != 0,
        ));
    }

    public function has(string $type, string $code): bool
    {
        return libevdev_has_event_code($this->device, EvdevCodes::type($type), EvdevCodes::code($type, $code)) == 1;
    }

    /**
     * The value libevdev holds for a code now: a key's 1 or 0, an axis's position.
     */
    public function value(string $type, string $code): int
    {
        return libevdev_get_event_value($this->device, EvdevCodes::type($type), EvdevCodes::code($type, $code));
    }

    public function axis(string $code): ?input_absinfo
    {
        return libevdev_get_abs_info($this->device, EvdevCodes::code('EV_ABS', $code));
    }

    public function label(): string
    {
        $name = libevdev_get_name($this->device);

        return ($name === '') ? $this->name : $name;
    }

    public function close(): void
    {
        if($this->open)
        {
            $this->open = false;
            libevdev_free($this->device);
            fclose($this->stream);
        }
    }
}
