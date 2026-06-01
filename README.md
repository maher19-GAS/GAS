# Global Authenticator System (GAS)

> Maher's future WWW technology and copyright. © 2026 maher19-GAS — MIT License.

GAS is a **headless, API-first authentication orchestrator** built on **Laravel 12.x**.
External web apps call a single, *intent-driven* API; internally GAS selects and
combines the strongest available authentication factors, adapts to real-time risk,
and manages multiple verified identities per user.

The full product specification lives in [`docs/BLUEPRINT.md`](docs/BLUEPRINT.md).

---

## Highlights

- **Intent-driven public API** (`/api/auth/v2`) — clients call `initiate` with an
  *action* (`login`, `payment`, `admin-access`); the engine returns one next step.
- **Orchestration engine** implementing the full blueprint pipeline:
  risk assessment → identity resolution → credential selection → verification →
  multi-identity selection → final assurance check → token issuance → post-auth audit.
- **State machine** for flows (`spatie/laravel-model-states`):
  `Pending → AwaitingCredential → AwaitingIdentitySelection → AwaitingStepUp → Completed | Failed`.
- **Multi-identity, history-aware selection** — a single profile owns many verified
  identities; the engine remembers the last-used identity per device/app.
- **Adaptive risk + step-up** — bot/low-reCAPTCHA/unknown-device signals raise the
  score; high-risk requests are blocked or forced to step-up to a passkey.
- **Passport (OAuth2) tokens** carrying GAS claims (`idp`, `al`, `sid`).
- **Larastan / PHPStan level 9** — the entire `app/` passes with **zero errors and no baseline**.
- **Blade Breeze** dashboard scaffolding for end-user profile management.

## Technology stack

| Concern | Choice |
|--------|--------|
| Framework | Laravel 12.x (PHP 8.3+/8.4) |
| Dashboard | Laravel Breeze (Blade + Tailwind) |
| OAuth2 server | `laravel/passport` |
| State machine | `spatie/laravel-model-states` |
| Audit log | `spatie/laravel-activitylog` |
| Roles (optional) | `spatie/laravel-permission` |
| Cache / flow store | Redis (via `predis/predis`) |
| Static analysis | `larastan/larastan` @ **level 9** |
| Tests | PHPUnit (Feature + Unit) |

## Public API (`/api/auth/v2`)

| Method | Endpoint | Auth | Purpose |
|--------|----------|------|---------|
| `POST` | `/initiate` | `X-Client-ID` | Begin a flow for an action |
| `POST` | `/continue` | `X-Client-ID` | Submit a credential / selection |
| `GET`  | `/session`  | Bearer | Current session, assurance level, CAEP signals |
| `POST` | `/logout`   | Bearer | Revoke token + back-channel logout signal |

### Example

```bash
# 1. Initiate
curl -X POST http://localhost:8080/api/auth/v2/initiate \
  -H 'Content-Type: application/json' -H 'X-Client-ID: my-app' \
  -d '{"action":"login","user_hint":"demo@gas.local",
       "context":{"ip":"8.8.8.8","device_info":{"fingerprint":"fp-1"}}}'
# => {"flow_id":"...","status":"more","next":{"type":"otp", ...}}

# 2. Continue with the emailed OTP
curl -X POST http://localhost:8080/api/auth/v2/continue \
  -H 'Content-Type: application/json' -H 'X-Client-ID: my-app' \
  -d '{"flow_id":"<id>","response":{"code":"123456"},
       "context":{"ip":"8.8.8.8","device_info":{"fingerprint":"fp-1"}}}'
# => {"status":"completed","session":{"access_token":"...","identity":{...}}}
```

## Local setup

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan passport:keys
php artisan passport:client --personal --name="GAS Personal Access Client"
npm install && npm run build
php artisan serve --host=0.0.0.0 --port=8080
```

Requirements: PHP 8.3+ with `mbstring, xml, curl, zip, sqlite3/pdo, bcmath, gmp, intl, openssl`,
Composer, Node 20+, and Redis (or set `CACHE_STORE=database` to skip Redis).

## Quality gates

```bash
# Static analysis — PHPStan/Larastan level 9, zero errors, no baseline
vendor/bin/phpstan analyse

# Test suite — Feature + Unit
php artisan test
```

Current status: **PHPStan level 9 → 0 errors**, **39 tests → 108 assertions passing**.

## Project layout (GAS-specific)

```
app/
  Enums/                  AssuranceLevel, AuthAction, NextStepType
  States/                 FlowState machine (Pending, AwaitingCredential, ...)
  DataTransferObjects/    DeviceContext, RiskAssessment, NextStep, FlowResult, SessionTokens, SelectedIdentity
  Services/Orchestration/ OrchestrationEngine, RiskEngine, CredentialVerifier,
                          IdentitySelector, TokenIssuer, FlowRepository
  Http/Controllers/Api/   AuthFlowController, SessionController
  Http/Requests/Api/      InitiateRequest, ContinueRequest
  Models/                 User, UserIdentity, WebauthnCredential,
                          UserClientPreference, AuthFlow, OtpCode
config/gas.php            Flow TTL & risk thresholds
routes/api.php            /api/auth/v2/* routes + rate limiters
```

## Implementation notes

- **WebAuthn / passkeys**: the engine models passkey availability, assertion
  counter checks and step-up. Full cryptographic verification is designed to be
  delegated to `asbiin/laravel-webauthn` in production; the reference verifier
  validates credential ownership and monotonic signature counters.
- **DPoP / FAPI 2.0 / Shared Signals**: hooks are present (session binding,
  back-channel logout audit events); cryptographic DPoP proof validation is a
  production integration point.
- **reCAPTCHA v3**: the risk engine consumes a `recaptcha_score` from the context
  payload; wiring a live secret is a deployment step (`config/gas.php`).
