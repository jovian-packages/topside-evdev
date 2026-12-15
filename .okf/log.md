# Log

## 2026-12-14

* **Creation**: `EvdevInput`, topside's `evdev` input driver on ext-evdev and ext-posi: nodes sorted by sysfs capabilities, opened read-only and non-blocking and handed to libevdev, woken on by the loop; keys by the kernel's code, mouse movement and wheels, game controllers as libevdev's state with xpad's X and Y put back. `EvdevInputTest` on uinput devices passed under sudo on fnk and gamingpc. [driver](architecture/driver.md) [testing](runbooks/testing.md)
