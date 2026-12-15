# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories; fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development; before 1.0 there is no response-time commitment.

## Security model

- The package reads `/dev/input/event*` and the capability files under `/sys/class/input`. It writes nothing.
- It opens only nodes of a kind something watches, read-only and non-blocking, and never grabs one: every other reader of a node still gets its events.
- What a node reports is a person's keys, mouse and controllers. An application that names `evdev` reads them whether or not one of its windows has the focus; topside hands a window its keys only while it is focused, but the application itself sees the machine's keyboard. Name `evdev` only for an output that owns the machine's input, such as a framebuffer or a panel.
- Access is the system's: the `input` group, or root.
