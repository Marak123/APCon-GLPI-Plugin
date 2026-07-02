# APCon — GLPI External API Connector

![GLPI](https://img.shields.io/badge/GLPI-11.x-1a7fbb)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![License](https://img.shields.io/badge/License-MIT-green)

**APCon** (API Connector) links your **GLPI 11** assets to external **REST / JSON / XML** APIs. It lets you:

- **Fetch** data about an asset (warranty end date, manufacture/ship date, model…) from a vendor API and **write it straight into GLPI fields**;
- **Send** asset data out to an API (`POST` / `PUT`);
- do it **on demand** (a button on the asset) or **on a schedule** (a CRON task);
- **notify** you (an in-app alert plus an optional email) when, for example, a warranty is due to expire within *X* days.

Everything is configured in the GLPI UI — no code required to add a new integration.

---

## Features

- **Connectors & endpoints** — a *connector* holds a base URL, authentication and the asset types it applies to; each *endpoint* is one call (method, path, body, response mapping, cache, CRON toggle, notification rule).
- **JSON *and* XML** — responses are parsed into a common shape, so the same dot/bracket path syntax (`Warranty.0.End`, `Warranty[0].End`, `data.items.0.name`) works for both. XML attributes are reachable under `@attributes`. XML is parsed safely (no external entities / XXE).
- **Field mapping** — map any response value to a GLPI column (e.g. `comment`) or an Infocom field (e.g. `infocom:warranty_date`), with `text` / `date` / `datetime` formatting.
- **Template variables** — build paths and bodies from asset data: `{{serial}}`, `{{otherserial}}`, `{{name}}`, `{{model}}`, `{{manufacturer}}`, `{{uuid}}`, or any asset column such as `{{locations_id}}`.
- **Authentication** — none, API key (custom header), Bearer token, or HTTP Basic. Secrets are **encrypted at rest** with the GLPI instance key and never returned to the form.
- **On-demand & CRON** — run from the **APCON** tab on an asset, or let the `apconRefresh` CRON task refresh all CRON-enabled endpoints on a schedule, honouring a per-endpoint **cache TTL**.
- **Notifications / alerts** — trigger on a date threshold, on request error, or after every fetch. Alerts are **de-duplicated** (the same condition never fires twice) and can be emailed.
- **Audit log** — every call and alert is recorded and viewable per connector, per asset, and globally under **Tools → APCON → Alerts / log**.
- **Custom-asset aware** — works with core assets and GLPI 11 custom asset definitions.
- **Theme-safe UI** — uses GLPI's Tabler CSS variables (light / dark friendly).

## Requirements

| Component | Version |
| --------- | ------- |
| GLPI      | 11.0 – 12.0 (the 11.x series) |
| PHP       | 8.2 or newer |

APCon uses GLPI's bundled Guzzle HTTP client; no extra dependencies are required.

## Installation

1. Copy this project into your GLPI `plugins/` directory. **The folder must be named `apcon`:**
   ```
   glpi/plugins/apcon/
   ```
2. In GLPI, open **Setup → Plugins**.
3. Find **APCON**, click **Install**, then **Enable**.

Installation creates the plugin's tables and registers the `apconRefresh` CRON task.

## Quick start

1. Go to **Tools → APCON → New connector** and fill in:
   - **Name**, e.g. `Vendor API`
   - **Base URL**, e.g. `https://api.example.com`
   - **Asset types** the connector applies to (Ctrl-click for several)
   - **Authentication** (and the key/credentials if needed)
   - **Notification email** (optional)
2. Open the connector → **Endpoints → Add endpoint**:
   - **Method** and **Path**, e.g. `GET /warranty?serial={{serial}}`
   - **Mapping** — for example `Warranty.0.End` → label `Warranty end` → field `infocom:warranty_date` → format `date`
   - **Cache**, **CRON** and **Notification** settings as needed
3. Open any matching asset → the **APCON** tab → **Fetch**. Mapped values appear in a table and are written to the target fields.

## Configuration reference

| Concept | Meaning |
| ------- | ------- |
| **Connector** | One API connection: base URL, authentication, applicable asset types, notification email. |
| **Endpoint** | A single call within a connector: method (GET/POST/PUT), path with variables, response mapping, cache TTL, CRON toggle, notification rule. |
| **Mapping** | A rule "JSON/XML path → label → (optional) GLPI field". |
| **Result (cache)** | The last values fetched for a given asset and endpoint. |
| **Log / alerts** | History of calls and notifications. |

**Notification rules**

- **Date within *X* days** — compares a mapped date field with today and alerts when *X* days or fewer remain (ideal for warranties).
- **Request error** — alerts when a call fails.
- **After every fetch** — alerts on each successful fetch.

## Permissions

Managed per profile under **Administration → Profiles → APCON**:

| Right                     | Description                                                        |
| ------------------------- | ----------------------------------------------------------------- |
| `plugin_apcon_connector`  | Create / read / update / delete connectors and endpoints.         |
| `plugin_apcon_use`        | Read fetched results and run the Fetch / Send buttons on assets.  |

## Security

- API keys and passwords are encrypted at rest with the GLPI instance key and are never sent back to the form.
- HTTP calls are time-limited (10 s connect, 20 s total) and never interrupt GLPI — failures are written to the log.
- Endpoints can only be run by users holding the *use* right.

## Uninstall

Uninstalling from **Setup → Plugins** drops the plugin's tables, removes its profile rights and unregisters the CRON task.

## Documentation & language

The plugin's user interface currently ships with Polish labels. A detailed step-by-step user manual (in Polish) is available in [`INSTRUKCJA.md`](INSTRUKCJA.md); this README is the English reference.

## License

Released under the [MIT License](LICENSE).

## Author

Created and maintained by **[Marak123](https://github.com/Marak123)**.
Developed with the assistance of **Claude Code (Opus 4.8)**.
