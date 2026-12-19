# Mainnet Facilitator Research & Due-Diligence

> **Policy:** Mainnet stays **LOCKED** behind `AGENTTOLL_ENABLE_MAINNET` in `wp-config.php` until `0.9.0`. AgentToll never stores private keysâ€”only the public `payTo` address.

---

## 1. Live `/supported` Probe Results (Read-Only, 2026-12-19)

| Facilitator | Endpoint | HTTP | Base Mainnet (`eip155:8453`, `exact`, v2) | Base Sepolia (`eip155:84532`, `exact`, v2) | Other Listed Networks |
|---|---|---|---|---|---|
| **x402.org** | `https://x402.org/facilitator/supported` | `200` | **No** (testnet only) | **Yes** (`v2 \| exact \| eip155:84532`) | `solana:EtWTRABZaYq6iMfeYKouRu166VU2xqa1`, `algorand:SGO1GKSzyE7IEPItTxCByw9x8FmnrCDe`, `aptos:2`, `stellar:testnet`, `hedera:testnet`, `xrpl:1`, v1 `base-sepolia`, v1 `solana-devnet` |
| **PayAI Network** | `https://facilitator.payai.network/supported` | `200` | **Yes** (`v2 \| exact \| eip155:8453`) | **Yes** (`v2 \| exact \| eip155:84532`) | `eip155:56`, `eip155:97`, `eip155:43114`, `eip155:43113`, `eip155:1329`, `eip155:713715`, `eip155:137`, `eip155:80002`, `eip155:196`, `eip155:1952`, `eip155:1187947933`, `eip155:324705682`, `eip155:42161`, `eip155:421614`, `solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp`, `solana:EtWTRABZaYq6iMfeYKouRu166VU2xqa1`, plus v1 equivalents |

---

## 2. Facilitator Comparison

| Feature | x402.org | PayAI Network | Circle Facilitator Service | Coinbase CDP |
|---|---|---|---|---|
| **Role** | Testnet-only sandbox | Hosted x402 v2 facilitator (no API key required for basic use) | Enterprise USDC facilitator (API-key mode) | Official Coinbase x402 facilitator (JWT auth) |
| **Base URL** | `https://x402.org/facilitator` | `https://facilitator.payai.network` | `https://api.circle.com/v1/facilitator/x402` *(verify exact host in Circle console)* | `https://api.cdp.coinbase.com/platform/v2/x402` |
| **Paths** | `/supported`, `/verify`, `/settle` | `/supported`, `/verify`, `/settle`, `/health` | `/supported`, `/verify`, `/settle`, `/status/{paymentId}` | `/supported`, `/verify`, `/settle` |
| **Auth** | None | None | `Authorization: Bearer <AGENTTOLL_CIRCLE_API_KEY>` | Per-request JWT (`Authorization: Bearer <JWT>`, 120s TTL, scoped to method/host/path) |
| **Pending / Status Flow** | Synchronous `/settle` | Synchronous `/settle` | Returns `settlement_pending` + `paymentId` + `retryAfterMs`; poll `GET /status/{paymentId}` | Synchronous `/settle` |
| **Fees (as documented)** | Free (testnet) | Credit-based after 1,000 free credits (exact pricing/terms **UNKNOWN** until provided by owner) | Documented in Circle enterprise pricing; **UNKNOWN** for public self-serve tier | Documented in CDP pricing; **UNKNOWN** for unauthenticated callers |
| **Regions (as documented)** | Global (testnet) | **UNKNOWN** (US-governed LLC) | Global / US-regulated | Global except sanctioned/restricted networks (unreachable from some networks) |
| **Reorg-Risk Disclaimer** | Testnet only | Standard L2 finality | **Explicit Base/Polygon reorg risk:** post-completion reorgs transition status to `failed` (`reason=reorged`) and are **never** auto-resubmitted | Standard L2 finality |

---

## 3. Due-Diligence Checklist (Before Enabling Mainnet)

### PayAI Network
- **Terms:** **UNKNOWN** until provided by owner (<https://payai.network>).
- **Fees:** Credit-based after 1,000 free credits; exact pricing **UNKNOWN** until provided by owner.
- **Uptime / Status:** Machine-readable `GET https://facilitator.payai.network/health` and `/discovery/stats` (no traditional status page documented â€” **UNKNOWN** SLA).
- **Supported Regions:** **UNKNOWN** (Delaware LLC; verify regional restrictions).
- **Data Handling:** Receives `paymentPayload` (signed authorization + payer address) and `paymentRequirements` (`payTo`, `resource`, `amount`).
- **Settlement Failure Reporting:** Synchronous HTTP error / `errorReason` in `/settle` response.

### Circle Facilitator Service
- **Terms & Privacy:** <https://www.circle.com/legal/terms> and <https://www.circle.com/legal/privacy-policy>
- **Fees:** **UNKNOWN** (requires Circle Developer / enterprise account).
- **Uptime / Status:** <https://status.circle.com>
- **Supported Regions:** **UNKNOWN** (varies by Circle entity/jurisdiction).
- **Data Handling:** Receives payment payloads, `payTo`, `resource`, and `amount` for verification/settlement.
- **Settlement Failure Reporting:** `settlement_pending` + `GET /status/{paymentId}` (`retryAfterMs`), and `failed` with `reason=reorged` if a Base reorg occurs.

### Coinbase CDP
- **Terms & Privacy:** <https://www.coinbase.com/legal/cloud/terms-of-service> and <https://www.coinbase.com/legal/privacy>
- **Fees:** **UNKNOWN** without CDP portal access.
- **Uptime / Status:** <https://status.cdp.coinbase.com>
- **Supported Regions:** Restricted in some networks/regions (note: unreachable from maintainer's network).
- **Data Handling:** Receives payment payloads and `paymentRequirements` signed with 120s scoped CDP JWTs.
- **Settlement Failure Reporting:** Synchronous `/verify` (`invalidReason`) and `/settle` (`errorReason`).

---

## 4. Roadmap Note
- **Automatic failover between facilitators** is intentionally **not** implemented in `0.3.0-beta` and remains a future roadmap item.
