---
okf_version: "0.2"
---

# jovian/topside-evdev

* [Driver](architecture/driver.md) - EvdevInput sorts Linux's input nodes by their sysfs capabilities, opens the kinds watched with ext-posi and libevdev, wakes on them through the loop, and reads keyboards, mice and game controllers.

# Runbooks

* [Testing](runbooks/testing.md) - Run the virtual input suite in an isolated Linux workbench and verify the extensions and device permissions used by CI.

# Log

* [log.md](log.md)
