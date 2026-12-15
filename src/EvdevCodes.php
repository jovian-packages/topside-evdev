<?php

namespace Jovian\Input\Evdev;

/**
 * The kernel's event types and codes, asked of libevdev by their names in linux/input-event-codes.h
 * and kept once asked: ext-evdev copies none of them in.
 */
final class EvdevCodes
{
    /** @var array<string, int> */
    private static array $known = [];

    public static function type(string $name): int
    {
        return self::$known[$name] ??= libevdev_event_type_from_name($name);
    }

    /**
     * @param string $type the type's name, such as EV_KEY
     */
    public static function code(string $type, string $name): int
    {
        return self::$known["{$type}:{$name}"] ??= libevdev_event_code_from_name(self::type($type), $name);
    }
}
