# Security Policy

## Reporting a Vulnerability
Please do not open public GitHub issues for security vulnerabilities (especially around token signing, payment proof verification, or replay bypasses).
Report issues privately to the repository maintainers with reproduction steps and affected version.

## Production Security Baseline
- Never enable `AGENTTOLL_ALLOW_MOCK` or `WP_DEBUG` on a production site.
- Always run WordPress over HTTPS so `Authorization: Bearer` tokens and payment proofs are encrypted in transit.
- Rotate `secret_key` immediately via Settings -> AgentToll WP or `wp agenttoll rotate-key` if compromised.
