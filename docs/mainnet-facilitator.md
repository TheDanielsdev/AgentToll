# Mainnet Facilitator Research & Due-Diligence

> **Policy:** Mainnet stays **LOCKED** behind `AGENTTOLL_ENABLE_MAINNET` in `wp-config.php` until `0.9.0`. AgentToll never stores private keysâ€”only the public `payTo` address.

---

## 1. Live `/supported` Probe Results (Read-Only, 2026-12-19)

| Facilitator | Endpoint | HTTP | Base Mainnet (`eip155:8453`, `exact`, v2) | Base Sepolia (`eip155:84532`, `exact`, v2) | Other Listed Networks |
|---|---|---|---|---|---|
| **x402.org** | `https://x402.org/facilitator/supported` | `200` | **No** (testnet only) | **Yes** (`v2 \| exact \| eip155:84532`) | `solana:EtWTRABZaYq6iMfeYKouRu166VU2xqa1`, `algorand:SGO1GKSzyE7IEPItTxCByw9x8FmnrCDe`, `aptos:2`, `stellar:testnet`, `hedera:testnet`, `xrpl:1`, v1 `base-sepolia`, v1 `solana-devnet` |
| **PayAI Network** | `https://facilitator.payai.network/supported` | `200` | **Yes** (`v2 \| exact \| eip155:8453`) | **Yes** (`v2 \| exact \| eip155:84532`) | `eip155:56`, `eip155:97`, `eip155:43114`, `eip155:43113`, `eip155:1329`, `eip155:713715`, `eip155:137`, `eip155:80002`, `eip155:196`, `eip155:1952`, `eip155:1187947933`, `eip155:324705682`, `eip155:42161`, `eip155:421614`, `solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp`, `solana:EtWTRABZaYq6iMfeYKouRu166VU2xqa1`, plus v1 equivalents |
| **Circle Gateway / x402** | `https://gateway-api-testnet.circle.com/v1/x402/supported` | `200` | **Yes** (mainnet `gateway-api.circle.com`, `eip155:8453`, `exact`, v2) | **Yes** (`v2 \| exact \| eip155:84532`) | `eip155:11155111`, `eip155:43113`, `eip155:421614`, `eip155:11155420`, `eip155:80002`, and other Circle Gateway testnets/mainnets |

---

## 2. Facilitator Comparison

| Feature | x402.org | PayAI Network | Circle Facilitator Service | Coinbase CDP |
|---|---|---|---|---|
| **Role** | Testnet-only sandbox | Hosted x402 v2 facilitator (free tier or API-key JWT) | Circle Gateway / Nanopayments x402 facilitator | Official Coinbase x402 facilitator (JWT auth) |
| **Base URL** | `https://x402.org/facilitator` | `https://facilitator.payai.network` | `https://gateway-api.circle.com/v1/x402` (testnet: `https://gateway-api-testnet.circle.com/v1/x402`) | `https://api.cdp.coinbase.com/platform/v2/x402` |
| **Paths** | `/supported`, `/verify`, `/settle` | `/supported`, `/verify`, `/settle`, `/pricing`, `/free-credits`, `/health` | `/supported`, `/verify`, `/settle`, `/status/{paymentId}` | `/supported`, `/verify`, `/settle` |
| **Auth** | None | Optional Ed25519 JWT (`AGENTTOLL_PAYAI_API_KEY_ID` + `AGENTTOLL_PAYAI_API_KEY_SECRET`, 120s TTL) | `Authorization: Bearer <AGENTTOLL_CIRCLE_API_KEY>` | Per-request JWT (`Authorization: Bearer <JWT>`, 120s TTL, scoped to method/host/path) |
| **Pending / Status Flow** | Synchronous `/settle` | Synchronous `/settle` | Returns `settlement_pending` + `paymentId` + `retryAfterMs`; poll `GET /status/{paymentId}` | Synchronous `/settle` |
| **Fees (dated 2026-12-20)** | Free (testnet) | **Dated 2026-12-20 (rates change daily — read live `/pricing`):** Base (`eip155:8453`) `exact` EIP-3009 ≈ `$0.0014` (`1.4` credits; live `/pricing` showed `$0.00137` EIP-3009 / `$0.00124` Permit2); `1,000` free credits per receiving wallet; testnets free; `$1 = 1,000` credits | **UNKNOWN** (check Circle Gateway / Nanopayments console) | Documented in CDP pricing; **UNKNOWN** for unauthenticated callers |
| **Regions & Sanctions** | Global (testnet) | **UNKNOWN** (US-governed LLC) | Global / US-regulated; subject to Circle sanctions-screening & compliance holds | Global except sanctioned/restricted networks (unreachable from some networks) |
| **Reorg-Risk Disclaimer** | Testnet only | Standard L2 finality | **Explicit Base/Polygon reorg risk:** post-completion reorgs transition status to `failed` (`reason=reorged`) and are **never** auto-resubmitted | Standard L2 finality |

---

## 3. Due-Diligence Checklist (Before Enabling Mainnet)

### PayAI Network
- **Terms & Privacy:** <https://payai.network/terms-of-service> and <https://payai.network/privacy-policy>
- **Fees (dated 2026-12-20; rates change daily — always read live `/pricing` or `/supported`):** Base (`eip155:8453`) `exact` EIP-3009 ≈ `$0.0014` per payment (`1.4` credits; live `/pricing` returned `$0.00137` for `eip3009` and `$0.00124` for `permit2`); `1,000` free credits per receiving wallet (`GET /free-credits?payTo=...`); testnets free (`0.00` credits); `$1 = 1,000` credits. On exhausted free credits without `AGENTTOLL_PAYAI_API_KEY_ID` + `AGENTTOLL_PAYAI_API_KEY_SECRET`, AgentToll fails closed (`503`) and shows a persistent admin notice with the `topUpUrl`.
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
