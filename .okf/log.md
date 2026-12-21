# Log

## 2026-12-21

* **CI and input registration.** The three Ubuntu jobs use published Topside components and verify POSI, Evdev and uinput. The test uses both service providers and checks text entry on the machine driver. See [testing](runbooks/testing.md).

* **Promotion**: the package moves to the 0.12 line: every requirement at ^0.12.0, Pest 5, branch alias 0.12.x-dev, the workflow clones the 0.12.x branches. ext-evdev is Linux-only, so the feature test was not run on the Mac; every file was checked with `php -l`.

## 2026-12-14

* **Creation**: `EvdevInput`, topside's `evdev` input driver on ext-evdev and ext-posi: nodes sorted by sysfs capabilities, opened read-only and non-blocking and handed to libevdev, woken on by the loop; keys by the kernel's code, mouse movement and wheels, game controllers as libevdev's state with xpad's X and Y put back. `EvdevInputTest` on uinput devices passed under sudo on fnk and gamingpc. [driver](architecture/driver.md) [testing](runbooks/testing.md)
