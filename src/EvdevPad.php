<?php

namespace Jovian\Input\Evdev;

use input_absinfo;
use Surface\Contracts\Input\GamepadAxis;
use Surface\Contracts\Input\GamepadButton;
use Surface\Contracts\Input\GamepadSnapshot;

/**
 * A game controller's node, read as state from what libevdev holds. Buttons are named by position, as
 * the kernel's gamepad codes are: BTN_SOUTH is the bottom face button whatever is printed on it.
 */
final class EvdevPad
{
    /**
     * @param bool $labelled the driver sends X and Y by label rather than by position, as xpad does:
     *                       its BTN_X (BTN_NORTH) is the west button and its BTN_Y (BTN_WEST) the north one
     */
    public function __construct(
        public readonly EvdevNode $node,
        private readonly bool $labelled,
    ) {}

    /**
     * Sticks read -1 to 1 about their middle, 0 inside the node's own flat; triggers 0 to 1 from their
     * minimum. ABS_Z and ABS_RZ are the triggers on a pad that has ABS_RX, and the right stick on one
     * that does not; BTN_TL2 and BTN_TR2 are the triggers, full or not, on a pad with no analog ones.
     * The hat is the dpad.
     */
    public function snapshot(): GamepadSnapshot
    {
        $node = $this->node;
        $buttons = [];

        foreach([
            'BTN_SOUTH' => GamepadButton::SOUTH,
            'BTN_EAST' => GamepadButton::EAST,
            'BTN_NORTH' => $this->labelled ? GamepadButton::WEST : GamepadButton::NORTH,
            'BTN_WEST' => $this->labelled ? GamepadButton::NORTH : GamepadButton::WEST,
            'BTN_TL' => GamepadButton::LEFT_SHOULDER,
            'BTN_TR' => GamepadButton::RIGHT_SHOULDER,
            'BTN_SELECT' => GamepadButton::BACK,
            'BTN_START' => GamepadButton::START,
            'BTN_MODE' => GamepadButton::GUIDE,
            'BTN_THUMBL' => GamepadButton::LEFT_STICK,
            'BTN_THUMBR' => GamepadButton::RIGHT_STICK,
            'BTN_DPAD_UP' => GamepadButton::DPAD_UP,
            'BTN_DPAD_DOWN' => GamepadButton::DPAD_DOWN,
            'BTN_DPAD_LEFT' => GamepadButton::DPAD_LEFT,
            'BTN_DPAD_RIGHT' => GamepadButton::DPAD_RIGHT,
        ] as $code => $button)
        {
            $buttons[$button->value] = ($buttons[$button->value] ?? false) || ($node->has('EV_KEY', $code) && ($node->value('EV_KEY', $code) != 0));
        }

        if($node->has('EV_ABS', 'ABS_HAT0X'))
        {
            $x = $node->value('EV_ABS', 'ABS_HAT0X');
            $buttons[GamepadButton::DPAD_LEFT->value] = $buttons[GamepadButton::DPAD_LEFT->value] || ($x < 0);
            $buttons[GamepadButton::DPAD_RIGHT->value] = $buttons[GamepadButton::DPAD_RIGHT->value] || ($x > 0);
        }

        if($node->has('EV_ABS', 'ABS_HAT0Y'))
        {
            $y = $node->value('EV_ABS', 'ABS_HAT0Y');
            $buttons[GamepadButton::DPAD_UP->value] = $buttons[GamepadButton::DPAD_UP->value] || ($y < 0);
            $buttons[GamepadButton::DPAD_DOWN->value] = $buttons[GamepadButton::DPAD_DOWN->value] || ($y > 0);
        }

        $analog = $node->has('EV_ABS', 'ABS_RX');
        $axes = [];

        foreach([
            'ABS_X' => GamepadAxis::LEFT_X,
            'ABS_Y' => GamepadAxis::LEFT_Y,
            'ABS_RX' => GamepadAxis::RIGHT_X,
            'ABS_RY' => GamepadAxis::RIGHT_Y,
            'ABS_Z' => $analog ? GamepadAxis::LEFT_TRIGGER : GamepadAxis::RIGHT_X,
            'ABS_RZ' => $analog ? GamepadAxis::RIGHT_TRIGGER : GamepadAxis::RIGHT_Y,
        ] as $code => $axis)
        {
            $range = $node->has('EV_ABS', $code) ? $node->axis($code) : null;

            if($range && !isset($axes[$axis->value]))
            {
                $axes[$axis->value] = $this->normal($axis, $range);
            }
        }

        foreach(['BTN_TL2' => GamepadAxis::LEFT_TRIGGER, 'BTN_TR2' => GamepadAxis::RIGHT_TRIGGER] as $code => $axis)
        {
            if(!isset($axes[$axis->value]) && $node->has('EV_KEY', $code))
            {
                $axes[$axis->value] = ($node->value('EV_KEY', $code) != 0) ? 1.0 : 0.0;
            }
        }

        return new GamepadSnapshot("evdev-{$node->name}", $node->label(), $buttons, $axes);
    }

    private function normal(GamepadAxis $axis, input_absinfo $range): float
    {
        $span = $range->maximum - $range->minimum;
        $results = 0.0;

        if(($span > 0) && in_array($axis, [GamepadAxis::LEFT_TRIGGER, GamepadAxis::RIGHT_TRIGGER], true))
        {
            $results = ($range->value - $range->minimum) / $span;
        }
        elseif($span > 0)
        {
            $middle = ($range->minimum + $range->maximum) / 2;
            $results = (abs($range->value - $middle) <= $range->flat) ? 0.0 : ($range->value - $middle) / ($span / 2);
        }

        return $results;
    }
}
