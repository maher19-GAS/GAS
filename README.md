Below is a complete, developer‑ready blueprint for building the **Global Authenticator System (GAS)** using Laravel 12.x, Blade Breeze, and a curated set of packages. It includes full integration of **Larastan (PHPStan) at level 9** to guarantee maximum static analysis security. The specification is presented without code; it is intended as a prompt that can be handed directly to a senior Laravel engineer or an AI‑assisted development workflow.

---

## Global Authenticator System (GAS) — Full Project Prompt

### 1. Project Overview
Build a **headless, API‑first authentication orchestrator** that gives external web applications a single, intent‑based API for logging in users. Internally, the system selects and combines the strongest available authentication factors, dynamically adjusts to risk, and manages multiple verified email identities per user. The goal is **maximum security, minimum client complexity**, all delivered from a central service.

The system will have two interfaces:
- **Public API** — stateless endpoints consumed by any web app (SPA, mobile, server‑side).
- **Admin Dashboard** — a Blade‑powered interface (Breeze) for users to manage their linked identities, passkeys, sessions, and for tenant administrators to configure policies.

### 2. Core Tenets
- **Intent‑driven API** — Clients never decide *how* to authenticate; they call `initiate` with an action (login, payment, admin‑access) and the orchestration engine returns a single next step.
- **Multi‑identity unified profile** — A single user profile can own multiple verified email addresses (or social logins). After proving the user’s identity, the API can ask which email identity to use for the session, with a memory of the last used identity per external app/device to reduce friction.
- **Assurance‑level policies** — Every action is mapped to a required assurance level (AL). The engine dynamically escalates based on real‑time risk signals.
- **Continuous security** — Sessions are bound to the device (DPoP) and continuously evaluated via Shared Signals, not just at login time.
- **Larastan level 9** — The entire codebase must pass PHPStan analysis at level 9 with Larastan installed, ensuring strict type safety, no mixed types, exhaustive generics, and early detection of potential vulnerabilities.

---

### 3. Technology Stack & Packages

| Package | Role |
|--------|------|
| **Laravel 12.x** | Foundation framework (PHP 8.3+) |
| **Laravel Breeze (Blade)** | Provides the admin dashboard scaffolding; we will heavily customise the views. |
| **Fortify** (under Breeze) | Backend actions: login, two‑factor, password reset. We will extend it with passkeys and adaptive orchestration. |
| **asbiin/laravel-webauthn** | Server‑side handling of FIDO2/WebAuthn (passkey registration, assertion). |
| **laravel/socialite** | OAuth2/OpenID Connect client for social logins (Google, Apple, Facebook), stored as additional user identities. |
| **laravel/passport** | Full OAuth2 server to issue access/refresh tokens to external apps. Custom claims will carry the selected identity ID and email. |
| **mewebstudio/laravel-recaptcha** | Integration with reCAPTCHA v3 or hCaptcha for bot protection. |
| **spatie/laravel-activitylog** | Auditing of every identity selection, step‑up, and risky event. |
| **spatie/laravel-model-states** | State machine management for authentication flows (e.g., `Pending`, `AwaitingPasskey`, `AwaitingIdentitySelection`, `Completed`). |
| **spatie/laravel-permission** | (Optional) For per‑identity roles if needed later. |
| **Laravel Horizon** | Queue management for sending OTPs, magic links, and processing risk checks. |
| **Redis** | Cache store for flow states, rate limiting, and user client preferences. |
| **Larastan (nunomaduro/larastan)** | PHPStan wrapper with Laravel‑specific rules. Configured to **level 9** – the strictest level, checking array shapes, generics, and strict comparison violations. |
| **FingerprintJS (client‑side)** | Collects device fingerprint (canvas, WebGL, fonts) to be sent in the `initiate` request. Not a server‑side package. |

All packages must be kept updated, and the code must use Laravel’s service container, contracts, and facades properly to satisfy Larastan’s reflection requirements.

---

### 4. Database Schema (Logical Design)

- **users** — Core profile: `id`, `name`, `password` (nullable), timestamps. No unique `email` column.
- **user_identities** — All verified ways a user can log in: `id`, `user_id`, `type` (email, phone, google, apple), `value` (email address or social ID), `is_verified`, `is_primary`, `metadata` (JSON), timestamps. Unique constraint on `type` + `value`.
- **webauthn_credentials** — (provided by the webauthn package, linked to user).
- **user_client_preferences** — Per‑device/app memory: `id`, `user_id`, `client_id` (hash of device fingerprint + external app ID), `last_identity_id`, timestamps. Unique on `user_id` + `client_id`.
- **auth_flows** — Ephemeral flow state (cached, but optionally persisted for resilience): `flow_id`, `user_id` (nullable), `state` (state machine value), `context` (JSON), `expires_at`.
- **oauth_clients** — From Passport, for registered external apps.
- **activity_log** — From spatie/activitylog, for audit trail.

All models must use strict typing, proper relationships, and Eloquent `casts`. Mutators and accessors must follow Larastan‑friendly patterns (no `mixed` returns).

---

### 5. Public API Design

Base path: `/api/auth/v2/`. All requests are JSON, stateless, and must carry a `X-Client-ID` header (external app identifier) plus a device fingerprint payload.

#### 5.1 `POST /auth/v2/initiate`
**Request:**
- `tenant` (optional, for multi‑tenant setups)
- `user_hint` (optional, can be an email, phone, or social ID)
- `action` (e.g., `login`, `payment`, `admin-access`)
- `context`: object containing `ip`, `device_info` (fingerprint data, platform details), `session_id` (if an existing session token is provided for step‑up)
- `client_metadata`: arbitrary data the external app wants echoed later

**Response:**
- `flow_id` (string)
- `status`: `more` or `completed`
- `next`: if `more`, an instruction object with `type` and `options`. Possible types:
  - `webauthn.get` — perform passkey assertion
  - `webauthn.create` — register a new passkey (on first login with a new device)
  - `otp` — enter a one‑time code (sent via email/SMS)
  - `magic_link` — check email for a magic link
  - `redirect` — redirect user to a social provider
  - `select-identity` — choose among multiple verified identities
- `session` (if `completed`): token set (access token, refresh token, expiration), the selected identity (`email`, `identity_id`)

#### 5.2 `POST /auth/v2/continue`
**Request:**
- `flow_id`
- `response`: the credential or selection made by the user (assertion result, OTP, magic link token from URL, identity ID, etc.)

**Response:** same structure as `initiate`; the cycle repeats until `status` is `completed`.

#### 5.3 `POST /auth/v2/logout`
**Request:** Bearer access token. **Result:** Server revokes the token, publishes a logout event via Shared Signals (back‑channel) to registered RPs.

#### 5.4 `GET /auth/v2/session`
**Request:** Bearer token. **Response:** current session status, assurance level, continuous evaluation signals (if any). Used by RPs to check if step‑up is required mid‑session.

---

### 6. The Orchestration Engine (Internal Complexity)

The core logic is implemented as a **pipeline of policy stages**, using `spatie/laravel-model-states` to manage the flow state object.

**Stages (executed in order):**
1. **Pre‑Authentication Risk Assessment** – Evaluate device fingerprint, IP reputation, geo‑velocity, time of day. If risk score is critical, immediately return an error or step‑up challenge (e.g., block, require email OTP).
2. **Identity Resolution** – If `user_hint` is given, locate a matching verified identity and load the user. If no hint, the flow stays unknown until a credential identifies the user.
3. **Credential Selection Policy** – Based on user’s registered credentials, device capabilities, and current assurance level requirement, decide which authentication method to offer. Strong preference order: passkey (platform or cross‑device), then push MFA, then TOTP, then magic link; never offer password alone unless explicitly allowed by policy.
4. **Credential Verification** – Validate the response (WebAuthn assertion, OTP, magic link token, social callback). If successful, the user is now “identified”.
5. **Account Identity Selection** – Look up all verified `user_identities` for the user. If only one, auto‑select. If multiple, check `user_client_preferences` for the current `client_id`. If a preference exists and is still valid, either auto‑select (if policy trusts the device) or mark it as `is_last_used` and return a `select-identity` step. The selection must be confirmed before a token is issued.
6. **Final Assurance Check** – Re‑evaluate risk with the now‑known user history. If the action requires a higher AL than the achieved one, trigger an inline step‑up (e.g., require a security key even after a passkey).
7. **Token Issuance** – Issue a Passport access token (JWT) with claims: `sub` (user ID), `idp` (selected identity ID), `email` (the chosen email), `act` (assurance level achieved), `session_id`. Attach DPoP binding if supported. Issue a refresh token with rotation and reuse detection.
8. **Post‑Authentication Actions** – Log the event, update `user_client_preferences` with the chosen identity, emit a `SessionEstablished` event for continuous evaluation.

All flow state is stored in Redis with a TTL of 5 minutes. The state machine enforces valid transitions (e.g., cannot skip to completed without credentials).

---

### 7. Multi‑Identity Handling & History‑Aware Selection

- A user can add new email identities via the dashboard (verification required). Social logins can be linked from the same dashboard.
- The `user_identities` table holds all verified identities. Only those with `is_verified = true` are presented in the selection step.
- **Last‑used memory:** The `POST /auth/v2/continue` endpoint, after receiving the selected identity, will upsert a row in `user_client_preferences` (keyed by `user_id` + `client_id`). For the next login from the same device/app, the orchestration engine’s identity selection stage reads this preference and either auto‑selects or pre‑highlights it.
- **Privacy:** The list of identities returned never contains more than the identities the user already proved they own by logging in (the user just authenticated), so no private data is leaked. The client must not persist the list permanently.

---

### 8. Security & Anti‑Abuse Measures

- **All communication over HTTPS** with HSTS.
- **DPoP (Demonstration of Proof‑of‑Possession):** Access tokens are bound to a key pair generated by the client. The token includes the hash of the public key, and each API call sends a DPoP proof. The resource server validates it. This prevents token replay.
- **FAPI 2.0 alignment:** API endpoints support mTLS for high‑security clients; authorization requests use Pushed Authorization Requests (PAR) for external OAuth flows; use JARM for signed responses.
- **Strict Content Security Policy:** The dashboard will have a CSP that prevents inline scripts; reCAPTCHA is loaded with a nonce.
- **Rate Limiting:** Laravel’s built‑in rate limiter applied per endpoint, per IP, per `client_id`. Account lockout after repeated failures, with device‑fingerprint‑aware locking to avoid cross‑user locking.
- **reCAPTCHA v3:** Integrated invisibly on the `initiate` endpoint if the risk engine deems it necessary. The response score is added to the risk context.
- **Static Analysis with Larastan level 9:** No code merges without passing `vendor/bin/phpstan analyse --level=9`. This ensures:
  - All return types, parameter types, and property types are fully declared.
  - Generics are used correctly on collections and custom classes.
  - No calls to `mixed`‑type methods; all Eloquent relationships are annotated or use precise model docblocks.
  - Strict comparison violations are treated as errors (e.g., potential type juggling).
  - Larastan’s rules for missing model properties, incorrect facade usage, etc. are enabled.
- **Regular Dependency Audits:** Run `composer audit` in CI.
- **Audit Trail:** `spatie/activitylog` configured to log every authentication event, identity selection, and risk decision. The logs are tamper‑proof and can be shipped to a SIEM.

---

### 9. Larastan (PHPStan Level 9) Implementation Strategy

To achieve level 9 with Larastan, the codebase must adhere to the strictest static analysis rules without suppressing errors en masse.

**Configuration:**
- Use `phpstan.neon` with `includes` from Larastan and set `level: 9`.
- Add the `bleedingEdge` option to catch new rules.
- Enable `checkMissingIterableValueType: true`, `checkGenericClassInNonGenericObjectType: true`, and `treatPhpDocTypesAsCertain: false` (or true for high precision).
- Disallow `mixed` type via `disallowedSymbols` if possible, but carefully.
- Use `universalObjectCratesClasses` if needed, but prefer specific DTOs.

**Code Requirements:**
- Every function and method must have complete parameter and return type declarations.
- Eloquent models must have `@property` docblocks for all columns (or use a model docblock generator like `barryvdh/laravel-ide-helper` – but only for dev; in production, the docblocks must be committed to avoid dynamic property calls).
- All relationships must declare the related model type using generics: `HasMany<Comment>` etc., or at minimum proper `@return` annotations.
- Collections must be typed as `Collection<int, Model>` or custom collection classes.
- The project must use DTOs (Data Transfer Objects) instead of plain arrays for responses and requests, with full type declarations.
- Strict comparisons (`===`) are enforced; any `==` usage will be flagged.
- Use `abort_if()` and similar Laravel helpers with explicit types.

**Continuous Integration:**
- A GitHub Actions workflow runs `phpstan analyse` on every push; it must pass with zero errors.
- The entire test suite (Pest or PHPUnit) must also pass, with coverage targets for critical authentication flows.

---

### 10. Dashboard (Blade Breeze) Features

The admin dashboard is primarily for end‑user profile management. It must be built on top of the Breeze Blade stack and extended.

**Pages:**
- **Profile:** Name, primary identity, linked identities (list), add new email (with verification), set primary.
- **Security:** Manage passkeys (list, add, remove), two‑factor methods (TOTP, recovery codes), view active sessions (with ability to revoke).
- **Social Links:** Connect/disconnect Google, Apple, etc. (using Socialite, stored as identities).
- **Activity Log:** A filtered view of recent logins, identity selections, and suspicious events (from activitylog).
- **API Clients (for developers):** If the user is also a tenant admin, they can register external OAuth clients (Passport management UI).

All views must use Tailwind CSS (Breeze default) and follow accessibility best practices. The dashboard is fully server‑rendered; no Livewire or Inertia.

---

### 11. Testing & Quality Assurance

**Feature Tests (Pest):**
- Complete authentication flows: initiate with unknown user, register passkey, login with passkey, identity selection (single and multiple), token issuance, DPoP validation, logout.
- Adaptive risk: simulate high‑risk login and verify step‑up is enforced.
- Replay attacks: stolen DPoP token must not work from another device.
- Rate limiting: verify 429 responses.
- History‑aware selection: after first selection, the next login from same `client_id` returns the preferred identity.

**Unit Tests:**
- Orchestration engine state machine transitions.
- Risk scoring logic.
- Token binding verification (DPoP proof checker).
- Policy evaluation (assurance level matching).

**Static Analysis:**
- PHPStan level 9 must pass on entire `app/` directory, with no baseline (all errors fixed).
- Rector for automated refactoring to strict types.

---

### 12. Implementation Phases

**Phase 1: Foundation**
- Set up Laravel 12, Breeze (Blade), Passport, Redis, Horizon.
- Configure database schema (users, user_identities, client preferences).
- Install Larastan and achieve level 9 on a clean codebase (strict types from day one).

**Phase 2: Core API & Flow Engine**
- Build the `auth/v2/initiate` and `continue` endpoints.
- Implement the state machine using `spatie/laravel-model-states`.
- Create the pipeline stages (risk, identity resolution, credential selection, identity selection, token issuance).
- Integrate `asbiin/laravel-webauthn` for passkey handling.
- Add magic link and email OTP support via Laravel’s notification system.

**Phase 3: Multi‑Identity & History**
- Build identity selection logic and the `select-identity` response.
- Implement `user_client_preferences` CRUD and querying.
- Ensure that when a user has only one verified identity, no selection prompt appears.

**Phase 4: Adaptive Security**
- Integrate FingerprintJS collection in the SDK and server‑side risk scoring.
- Wire reCAPTCHA v3 as a passive step in the risk engine.
- Implement DPoP token binding (custom Passport guard or middleware).
- Add continuous access evaluation signals (SSF/CAEP) via events.

**Phase 5: Dashboard**
- Customise Breeze views to add identity management, passkey management, activity log.
- Build the OAuth client management for tenants (optional).

**Phase 6: Hardening & Audit**
- Run full penetration testing and security review.
- Set up CI with PHPStan level 9, Larastan, Rector, and all tests.
- Produce API documentation (OpenAPI) and client SDKs.

---

### 13. Final Deliverable

A fully functional, production‑ready authentication system that can be consumed via a single, simple API by any external app. The internal orchestration invisibly applies the strongest security, supports multiple identities, and remembers preferences—all while the codebase maintains **PHPStan level 9 compliance**, guaranteeing the highest degree of type safety and static analysis protection against common vulnerabilities.

This blueprint contains all architectural decisions, package choices, and implementation details required to build GAS without writing a single line of code in this prompt. The developer should use this as the authoritative specification.
