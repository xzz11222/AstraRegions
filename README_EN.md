# AstraRegions 1.1.0

GUI region protection for PocketMine-MP 5 — runs on any API 5.x build (Bedrock up to 1.21.120).

## What is new in 1.1.0

- **Full RU/EN localization.** Every message, form, button and flag label lives in `Lang.php`. With `language: auto` each player is served in the language reported by their client.
- **Multi-API compatibility.** `Compat.php` probes the runtime instead of assuming signatures (`setNoClientPredictions` / `setImmobile`, `getLocale`, explosion position). Volatile events are split into separate listeners registered inside `try/catch`, so a renamed event costs one feature instead of the whole plugin.
- **Permissions.** `astraregions.admin` (manage any region) and `astraregions.bypass` (ignore flags). Regular players can only edit or delete regions they own.
- **Overlap bug fixed.** Membership in one region used to skip the checks for every other region; overlapping regions are now all evaluated.
- **Limits.** `max_regions_per_player`, `max_volume`, `prevent_overlap`.
- **Performance.** Per-world region index and throttled deny messages (`deny_message_cooldown`).
- **Data safety.** Atomic `regions.json` writes (temp file + rename) and a save on plugin disable.

## Commands

| Command | Description |
| --- | --- |
| `/rg` | Open the GUI |
| `/rg pos1` / `/rg pos2` | Set the selection points |
| `/rg create <name>` | Create a region from the selection |
| `/rg delete <name>` | Delete a region |
| `/rg list` | List available regions |
| `/rg info <name>` | Region details |
| `/rg here` | Regions at your position |
| `/rg flag <name> <flag> <on/off>` | Toggle one flag |
| `/rg flagall <name> <on/off>` | Toggle every flag |
| `/rg reload` | Reload config and regions |

Aliases: `/region`, `/regions`.

## Flags

`build`, `break`, `place`, `interact`, `use`, `pvp`, `pvp-mob`, `chat`, `item-drop`, `tp`, `fly`, `bow`, `ender-pearl`, `tnt`, `falling-blocks`, `enter`, `mob-spawn`.

An enabled flag means the action is **denied** for anyone who is not the owner or a member.

## config.yml

```yaml
language: auto        # ru | en | auto
max_regions_per_player: 5
max_volume: 250000
prevent_overlap: true
deny_message_cooldown: 1.5
```

## License

AstraAuthX Non-Sale License 1.1 — free to use and modify, selling is not allowed.
