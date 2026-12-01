# WhatsApp AI Agent Marketplace

Starter Laravel project for a B2B SaaS marketplace of industry-specific WhatsApp AI agents.

## Project Structure

```text
app/Domains/
├── AgentRuntime/   # Multi-step task state machine, LLM orchestration, agent tools
├── Inbox/          # Team inbox, human handover, approval requests
├── Integrations/   # External CRM, calendar, and e-commerce adapters
├── KnowledgeHub/   # Business FAQs, listings/products, documents, versioning
├── Marketplace/    # Prebuilt agent templates, onboarding, tenant installations
└── WhatsApp/       # Meta Cloud API webhook verification, ingestion, messaging guardrails
```

## Quick Start

```bash
php artisan serve
php artisan test
```

## Environment Variables

Set your Meta WhatsApp Cloud API credentials in `.env`:

```dotenv
WHATSAPP_API_VERSION=v22.0
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_APP_SECRET=
```

Webhook endpoints:
- `GET /api/webhooks/whatsapp` — Meta webhook verification (`hub.challenge`)
- `POST /api/webhooks/whatsapp` — Inbound WhatsApp events (verifies `X-Hub-Signature-256` when `WHATSAPP_APP_SECRET` is set)
