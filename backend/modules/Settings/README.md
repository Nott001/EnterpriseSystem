# Settings module

- **Owns:** Typed, validated, versioned configuration.
- **Tables:** `sys_settings`
- **Built in spec:** 04 (core), 06 (UI)
- **Published contracts:** `SettingsReader`, `SettingsSchema`, `SettingDefinition`, `SettingType`, `Events\SettingsChanged` (all in `Contracts\`).

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
