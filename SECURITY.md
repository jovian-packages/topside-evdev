# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories. Fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Use **Report a vulnerability** on this repository's **Security** tab to report it privately. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development. Before 1.0 there is no response-time commitment.

## Security model

- **Machine-wide input.** The driver can receive keystrokes, mouse actions and controller events regardless of which window has focus. Topside's focus rules govern delivery to a window. They do not restrict what the application can read. Avoid logging raw input or including personal keystrokes in reports.
- **Device access.** The driver reads capabilities under `/sys/class/input` and opens watched kinds of `/dev/input/event*` nodes read-only and non-blocking. It never grabs a device exclusively. Prefer device-specific permissions. Membership in the system's `input` group can expose other users' input.
- **Test devices.** Only the test creates devices and writes synthetic input through `/dev/uinput`. Run it on an isolated, disposable Linux host with no interactive desktop. The application does not need write access to uinput.
- **Reports.** Include PHP, kernel, libevdev and extension versions, the device type and a synthetic reproduction where possible.
