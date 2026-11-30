# ActiveFit — Security Architecture

> **Path:** `docs/architecture/security.md`  
> **Version:** 1.0 (2026-11-05)  
> **Status:** DRAFT — ready for review  
> **Stack:** Laravel + Inertia.js + Vue 3 + TypeScript + MySQL  
> **Scope:** public website, CMS, customer panel, staff panel, administration, membership sales, Przelewy24 and PDF delivery.

## 1. Purpose and authority

This document describes security boundaries, concrete implementation rules and testable controls for ActiveFit. It is an **architecture specification**, not a substitute for legal review or operational infrastructure configuration.

**Source of truth (priority):** confirmed decisions in `docs/product/requirements.md` → accepted ADRs in `docs/architecture/decisions/` → `docs/architecture/overview.md`, `database.md`, `cms.md`, `business-flows.md` → this document → implementation details. If documents conflict, stop the affected implementation and record an ADR; do not silently choose a rule.

**Confirmed:** `customer`, `employee`, `admin`; checkout with and without account; purchase for another holder; unlinked guest purchases; unique normalized phone and e-mail within `users`; admin created by idempotent seeder; every role manages its own profile; administrator manages employees, CMS, prices and global settings; staff searches holders and registers reception sales/entries, but cannot manage employees or global settings; audit of critical actions; mandatory PDF after confirmed payment, including advance renewals; acceptance of the published regulation version for online checkout.

**Open and security-relevant:** refund/cancellation permissions (`OD-04`), underage purchasers (`OD-07`), retention periods (`OD-11`), and exporting advanced reports (`OD-09`). Do not grant capabilities or implement destructive workflows for unresolved areas without approval.

## 2. Trust boundaries and threat model

```mermaid
flowchart LR
  Browser[Public / customer / staff browser] -->|HTTPS + session + CSRF| App[Laravel + Inertia]
  App -->|SQL with scoped queries| DB[(MySQL)]
  App -->|private filesystem| Private[Private membership PDFs]
  App -->|public curated assets| Public[Public CMS media]
  App -->|signed server-to-server calls| P24[Przelewy24]
  P24 -->|untrusted notification until verified| Webhook[Payment callback]
  Webhook -->|validate and verify| App
  App -->|queued delivery| Mail[Mail provider]
  Worker[Queue workers / Scheduler] --> DB
  Worker --> Private
  Worker --> Mail
```

**Protected assets:** account credentials, personal details, purchase/holder records, payment state, membership dates and balances, PDF documents, price catalogue, regulation acceptance, audit records and staff privileges.

**Primary threats:** unauthorized record access (IDOR), privilege escalation, account enumeration/brute force, guest identity confusion, forged/replayed payment callbacks, double activation or double redemption, XSS via rich-text CMS, malicious image uploads, PDF disclosure, secrets exposure and tampering with audit history.

Never trust Vue form state, route IDs, browser prices, query parameters, payment return URLs, uploaded MIME declarations or callback bodies as authority.

## 3. Authentication and account lifecycle

### 3.1 Session-based application

- Use Laravel session authentication for same-origin Inertia pages; do not introduce bearer tokens or a public API without a separately approved use case.
- Enable CSRF protection on state-changing browser routes; do not exempt ordinary checkout, CMS, login, account or staff routes. The provider callback is a separate, explicitly scoped endpoint using provider verification instead of browser CSRF.
- Enforce HTTPS in production, secure session cookies, `HttpOnly`, appropriate `SameSite`, session rotation after login, session invalidation after logout, and session expiry. Configure `SESSION_SECURE_COOKIE=true` in production and review proxy/TLS termination.
- Use Laravel password hashing (current supported hasher), framework password reset flow, strong password validation and account login throttling. Never email plaintext passwords.
- For accounts created by admin, send a single-use, time-limited password-set invitation via email; do not reveal account existence through public endpoints.
- Email is verified when registered and re-verified when changed. An unverified new email must not silently inherit sensitive access; keep sensitive contact/delivery decisions explicit.

### 3.2 Employee provisioning / suspension

- Admin creates and edits staff account data and role and can suspend access; staff cannot do this.
- Authorization middleware must check `is_active` (or equivalent) **on every protected request**; a suspended user's pre-existing session is not sufficient to continue operating. Invalidate relevant sessions when feasible and reject subsequent requests.
- Record who created, changed role or suspended an employee; do not log password hashes or reset tokens.
- Employee invitation links are short-lived, single-use and invalidated on use; rate limit redemption.

**Employee lifecycle implementation — TASK-009 (2026-11-13):** `/admin/pracownicy` and every create/edit/access/invitation endpoint require active verified administrator access plus target `UserPolicy` checks. The module manages `employee`/`admin` accounts; it does not promote customers or expose destructive removal. Self-targeted staff management is denied; own contact/password settings remain available, while staff/admin self-deletion is also denied. Mutations lock administrator rows in ID order, reload the actor and target, and reauthorize inside the transaction, preventing a stale demoted actor from completing another privileged change. Contact input is normalized/unique and race-driven DB conflicts become validation errors. Suspension rotates remember tokens, removes database-backed sessions and setup tokens, and the existing global active-account middleware rejects suspended sessions/2FA challenges. Changing the session store requires equivalent session revocation support.

Invitation delivery uses an after-commit `SendEmployeeInvitation` job (three attempts, backoff beyond broker throttling), an undisclosed random initial password and Laravel's existing hashed password-token broker. No plaintext password or raw token is stored in audit/job payloads. The welcome message links to the existing password-set view; expiry follows the broker setting (default 60 minutes). Setting the initial password atomically marks the invitation accepted and the email verified as proof of email ownership. Reset handling locks the current user/token and rechecks validity before consuming it, denying repeated/expired/foreign tokens and suspended pending staff. New invitation jobs skip stale email hashes, suspended/deleted/non-staff/accepted accounts. Resending never alters the password; only pending non-suspended invitations can be resent. Delivery failure leaves the account pending and retries delivery; public forgot-password remains the same generic response and may also establish the invited email owner's password. Admin email edits revoke the token for the locked current identity, reset verification and queue the appropriate invitation/verification message.

Employee creation, edits, suspension/resumption and explicit invitation requests write redacted audit entries in the same transaction. Actor role/ID, subject ID, UTC time, safe role/suspension before/after and names of changed fields are retained; raw names, phone/email, password hashes and tokens are excluded. Audit write failure rolls back the mutation and credential/session revocations. The initial model blocks instance updates/deletes and exposes no write API; raw query/DB-level protection and the broader audit reader/service are TASK-010, not claimed as complete here.

**Invitation presentation update — 2026-11-16:** the new activation view is selected only after verifying the requested email/token against the configured password broker and checking pending invitation, staff role and suspension state. Invalid/expired/foreign tokens retain the same generic reset view with no staff-context props. Context detection uses the existing 200ms minimum authentication timebox; this is not a claim of eliminating all timing side channels. Rendering never consumes the token or changes account state. The existing transactional reset action remains responsible for actual password setup, invitation acceptance, email verification and token consumption; client flags cannot activate an account. Password constraints are derived from the existing server rules, without changing policy to match demo HTML.

### 3.3 Initial administrator seeder

- `AdminUserSeeder` gets initial identity and secret via environment/secret manager; no default passwords or real credentials in git, tests, logs or examples.
- The seeder is idempotent and **never upgrades an existing arbitrary user matched only by email**. On collision, fail clearly and require manual authorized intervention.
- Re-running the seeder must not reset the existing admin password or change privileges unexpectedly. Provide an explicit controlled bootstrap path (e.g. unique bootstrap marker or fail-closed first deployment procedure).
- Do not leave production seed credentials exposed to runtime after provisioning.

**Implementation — TASK-007 (2026-11-13):** `AdminUserSeeder` is explicit opt-in, separate from the default/demo seeders. `config/bootstrap.php` reads `BOOTSTRAP_ADMIN_NAME`, `BOOTSTRAP_ADMIN_EMAIL`, `BOOTSTRAP_ADMIN_PHONE` and `BOOTSTRAP_ADMIN_PASSWORD`; the example environment contains only empty placeholders. Initial passwords require 12 characters with mixed case, a number and a symbol, and use the application's configured hasher. The operator-provided email is trusted/marked verified for initial panel access; no notification is sent. Contact values are normalized using the account conventions. A nullable unique `users.bootstrap_key = initial-admin` distinguishes this account from arbitrary existing admins. Creation is transactional; unique email, phone and marker constraints also protect against competing writes, with bounded transaction retries for deadlocks. Collisions fail without promotion or overwrite. Reruns for the same marked admin/email preserve every field (including password and suspension) and need only the email configuration. Changed identity or revoked admin role fails closed and requires authorized review. The marker is hidden and excluded from mass assignment. Remove bootstrap secrets from deployment/runtime configuration and any configuration cache after provisioning; rebuild caches and restart persistent processes. Tests use synthetic credentials and notification fakes. See `README.md` for local commands.

### 3.4 Personal profile for every role

- `customer`, `employee`, `admin` may update **only their own** first name, last name, normalized phone and email and may change password with verification of existing password.
- `role`, `is_active`, permission lists and historical purchase snapshots must not be mass-assignable from profile forms.
- `users.email` and normalized `users.phone` have database unique indexes. Validate in Laravel and handle race-driven unique-constraint failures with a friendly message.
- E-mail changes require re-verification. Changing profile fields never rewrites `orders`/`memberships` snapshots or previously issued PDFs.

**Implementation — TASK-008 (2026-11-13):** profile reads and writes use `UserPolicy` for the authenticated account. The response exposes a dedicated four-field `profile` prop; phone and separate names are not added to global shared props. Update requests require first/last name, normalized unique email/phone, and reject access fields, bootstrap marker and target identifiers (including query `user_id` on mutation). Password changes require the current password, matching confirmation, the configured password rules and own-account policy; protected fields are rejected. `UpdateUserProfile` reloads/locks the authenticated row, saves only validated contact fields and handles unique-constraint collisions as validation errors with transaction rollback. Email changes clear verification and dispatch `SendProfileEmailVerification` after commit (three attempts with backoff). Jobs skip deleted/suspended/verified accounts or mismatched email hashes; delivery failure cannot restore verification or undo the profile. Laravel signed links bind the account ID and current email hash, rejecting links for earlier addresses; existing verified middleware blocks sensitive panels until confirmation. Profile/resend and signed verification routes remain accessible for the owner's verification flow. No guest matching or reassignment occurs. Order/membership/PDF snapshot regression tests must be added with those modules; their schemas do not yet exist.

## 4. Authorization model

Use server-side route middleware + Laravel Policies / Gates; query scoping is mandatory. UI hiding is optional UX, **not authorization**. Prefer an explicit small role/ability map over introducing a permission framework without a requirement.

Legend: **R** read, **W** write/use, **OWN** only records strictly linked to the authenticated account, **—** forbidden, **TBD** blocked pending ADR.

| Resource / operation | Guest | Customer | Employee | Admin |
|---|:---:|:---:|:---:|:---:|
| Public pages, public catalogue, published CMS | R | R | R | R |
| Checkout without account (one membership per order) | W | W | W¹ | W¹ |
| Read own profile / edit own profile / password | — | OWN | OWN | OWN |
| Own registered purchases and membership history | — | OWN | —² | —² |
| Access historical guest purchases through account linkage | — | — | — | — |
| Lookup holders by phone, including guest holders | — | — | R | R |
| View holder's membership status / entry history | — | OWN³ | R | R |
| Register one limited-entry usage | — | — | W | W |
| Reception sale (cash/card confirmation) | — | — | W | W |
| Modify plan prices and sale availability | — | — | — | W |
| Create/edit/suspend employees and assign roles | — | — | — | W |
| Edit CMS, regulations, images and settings | — | — | — | W |
| View full audit log | — | — | — | R |
| Retry failed membership PDF email | — | — | — | W |
| First-visit activation of paid membership | — | — | W | W |
| Issue refund / cancel paid membership | TBD | TBD | TBD | TBD |
| Export sensitive customer data | — | — | — | TBD |

¹ Reception purchase is a protected staff action, distinct from public checkout.  
² Staff/admin can review holder records via operational scopes, not by impersonating a customer's account.  
³ Customer access requires an explicit secure relationship to the **holder/purchase** in that account. **Matching a phone number, email address or name is never evidence of ownership.** Purchasing for someone else does not automatically grant access to that person's full account or history.

**Policy examples:** `MembershipPolicy::view`, `MembershipEntryPolicy::create`, `MembershipPlanPolicy::update`, `EmployeePolicy::manage`, `CmsPostPolicy::update`, `AuditLogPolicy::viewAny`. Controllers must authorize before reading/updating records; use scoped Eloquent queries to prevent cross-owner lookup.

## 5. Guest checkout, identity and family purchases

- Guest checkout creates no temporary account and no auto/manual merge into newly registered users (`OD-05`).
- Store a snapshot of **purchaser** and **holder** separately. Do not infer identity solely from matching contact fields. Several holders can share a phone; staff search shows distinct names and membership context.
- Unique email and normalized phone constraints apply to `users`, **not** guest order contacts. Phone normalization is consistent at registration, lookup and checkout.
- Do not expose lookup results, guest order histories or a holder's membership through an unauthenticated `?phone=...` or `?email=...` endpoint. Staff lookup requires role authorization and throttling; avoid bulk enumeration.
- Purchase for another person: contact details for PDF delivery are explicitly provided and validated; the email destination is not treated as proof of holder's account ownership.
- Guest status/document access (if later offered) requires an unpredictable expiring signed/token-based capability, scoped to exactly one order/document, never an order ID alone. Do not implement a generic public search by identity.
- Online purchase must save the accepted **published** regulation version and acceptance timestamp with the order; fail closed if no valid published version exists. Acceptance is separate from optional marketing consent.
- Rules for minors remain OPEN (`OD-07`) and must not be inferred from family purchasing functionality.

### Sales persistence foundation — TASK-019 (2026-11-20)

Eight new domain tables preserve separate purchaser/holder snapshots and optional explicit account links, without guest matching or public/private sales endpoints. Money casts reject floats, numeric strings and negative values; database CHECKs enforce integer range and PLN. Historical models lock original rows and reject snapshot/identity/amount changes, once-written timestamp changes and deletion, including quiet saves. The query builder blocks ordinary bulk mutation bypasses; raw SQL/base builders are outside those protections and prohibited for application sales writes. Unique order/membership and operation keys provide the persistence foundation for later idempotent Actions.

Contacts, provider identifiers and document paths are hidden from default model serialization; authorized DTOs and scoped PDF/status tokens remain required when implementing access. Public order references are not secrets or authorization. No provider payload, card data, secrets, emails or PDF files are generated here. FK restrictions preserve financial history, including user and staff references; the account-deletion/retention integration remains gated by OD-11 before live sales. Existing users and audits are unchanged. Schema guards do not replace future server-side role/ownership checks, P24 verification, order-level locking, atomic audit/entry writes or approved renewal/recipient policies. Regulation FK/time persistence and historical binding are tested; the required checkout acceptance flow remains TASK-022/030.

## 6. Payments and order integrity (Przelewy24)

**Direct catalog categories — TASK-020C (2026-11-23):** the current hierarchy is category → plans/services, superseding group-related behavior in the dated notes below. Group routes/models/policies and request fields are removed; legacy group payloads are rejected. Category selection uses server-validated keys, category FKs and the shared catalog lock; private category/service mutations retain active-admin authorization, revisions and atomic audit. Hidden categories exclude all their direct products from public pricing/homepage; flattening carries former hidden-group state to child flags. Schema/data migration preserves actual prices and financial snapshots; legacy group metadata are retained only for reversal, never exposed in DTOs or UI. Services remain informational and cannot issue passes or initiate payments.

**Editable categories — TASK-020B (2026-11-23):** category routes reuse the active verified administrator gate and repeat policy authorization in the action. Category keys are server-owned and immutable through requests; group mutations validate and lock existing category keys. The shared catalog mutex serializes assignment/deletion, revisions reject stale writes, and audit commits atomically. Public filters and group/plan reads require published parent categories, including ungrouped gym passes; hidden parent data are never included in DTOs. Names are plain Vue-escaped text. Used categories and the default gym category cannot be deleted through the application. No changes to purchaser/holder data, amounts or historical membership terms are introduced.

**Reference pricing groups/services — TASK-020A:** `admin.pricing.*` applies auth/verified/active-admin middleware plus policy authorization in requests, controllers and actions. Requests allowlist group/service fields, enum categories, existing group references, publication booleans and exact decimal-string money. Shared catalog locking protects group assignment/removal, per-row revisions reject stale updates/deletes and audit records safe field/price changes atomically. Nonempty groups cannot be deleted. Public group DTOs include only published children of published groups; plans also require active/public flags and a visible parent. Hiding a parent hides its featured plans on the homepage. Names are Vue-escaped, filters reveal only already-public DTOs, and no placeholder contact/prices are seeded. Informational services are never checkout products and cannot issue memberships. Existing financial snapshots remain unchanged.

**Catalog administration — TASK-020:** all `admin.plans.*` routes require authenticated, verified, active administrators, and `MembershipPlanPolicy` is repeated in the mutation action. Form Requests reject forged currency/grosz/internal terms, validate coherent duration/entry settings and accept decimal price strings without float arithmetic. Only allowlisted catalog fields are written. Plain descriptions are Vue-escaped; public DTOs expose active/public plans without internal terms, editor revision or purchase data. A singleton lock protects the featured cap across concurrent creates/edits; per-plan revision prevents stale edits/deletes. Catalog changes and safe audit summaries (integer price and boolean flags, no free-text/contact values) commit together. Referenced plans cannot be deleted and edits leave historical purchases unchanged. Rate limits separate catalog reads/writes. No checkout endpoint is exposed by this task; TASK-022/030 must recheck the selected plan's availability and authoritative price within the purchase transaction, independently of the listing.

**Security invariant:** a browser redirect / “success” URL never marks an order paid. Only a verified server-to-server result, checked against the local order, can finalize online payment.

Required flow:

1. Client submits a selected `membership_plan_id` and purchaser/holder data; the server loads the current plan, approved terms and price in integer **grosz**; ignore client-supplied price, currency, dates and approval flags.
2. Persist a pending order with immutable snapshot, unique merchant/order reference and exactly one intended membership. Registration/initiation with Przelewy24 occurs server-side; store transaction references and attempts.
3. Receive callback at a dedicated public endpoint: validate required fields, amount/currency, merchant identity and transaction references; verify notification using the provider-prescribed signature and server-to-server confirmation/verification flow. Follow **the integration guide matching the selected Przelewy24 API version**; do not implement a guessed signature algorithm.
4. Under a DB transaction and row lock / unique constraint, transition payment and order to confirmed **only once**; create no more than one membership for the order. Reject unexpected status transitions, mismatched amounts and replayed state changes.
5. Commit. Dispatch PDF/email job **after commit**. Failed email delivery changes neither payment nor membership and cannot retrigger payment processing.

Other controls:

- Store secrets in environment/secret storage, never Git or frontend JS. Never log full webhook secrets/signatures, card data or credentials.
- Rate limit checkout/payment creation and prevent duplicate button clicks **server-side**, not just in Vue.
- Distinguish network timeout/unknown payment state from confirmed failure; reconciliation must not duplicate membership issuance.
- Reception cash/card: employee records confirmed receipt of payment; `sales_channel`, `payment_method`, `paid_at` and actor are stored. Browser input cannot set arbitrary `paid_at` or override plan price without a separately authorized action.
- Refunds, cancellation and corrections (`OD-04`) are **not yet authorized flows**; do not add a generic mutation route until approved.
- Persist payment timestamps in UTC; interpret business dates in `Europe/Warsaw`.

## 7. Membership lifecycle, entries and race conditions

- All membership visibility and mutation operations are authorized against current actor and holder. Membership history, entry history and audit survive expiration.
- Monthly expiry follows the **confirmed OD-01 calendar rule** from `requirements.md`; critical date computation is a server-side tested domain operation.
- Advance renewal starts after current membership's expiry; entry-based renewal carries forward unused entries once. Different-type renewals and transfers after expiry are still OPEN; no invented conversion rules.
- One entry redemption must be **atomic**: require a valid usable membership, lock the row or use an equivalent atomic conditional update, decrement once, append a `membership_entries` record with UTC `used_at` and employee actor, and audit the operation. Never permit negative balance, double transfer or redemption against an expired/cancelled membership.
- Treat accidental double clicks and simultaneous actions as concurrency risks; an operation request ID/idempotency key is recommended in addition to DB transactions for entry registration.
- **Activation at first visit is CONFIRMED** (`ADR-001-activation`). Staff/admin may activate only a verified paid pass. Dates and actor are written once, atomically with audit. Frontend controls alone are not authorization.

## Potwierdzona reguła aktywacji — ACT-01 (2026-11-05)

**CONFIRMED:** opłacenie zakupu wydaje karnet o statusie `pending_activation`, ale **nie uruchamia** jego okresu ważności. Przy **pierwszej wizycie posiadacza** pracownik lub administrator weryfikuje właściwy karnet i uruchamia okres ważności; zapisujemy `activated_at` (UTC), `activated_by_user_id`, `starts_on` (lokalny dzień wizyty według `Europe/Warsaw`) i wyliczone `expires_on` (włącznie) według zakupionego snapshotu planu. Nie można aktywować nieopłaconego karnetu. Powtórzenie aktywacji niczego nie przelicza. Zapis aktywacji i audytu jest atomowy.

**Przedłużenia:** opłacone przedłużenie aktywnego karnetu o tym samym obsługiwanym typie ma przyszły okres od `previous.expires_on + 1 day` — **bez ponownej wizyty aktywacyjnej**. Dla karnetu, który sam jeszcze nie został aktywowany, sposób kolejkowania następnych zakupów pozostaje `OPEN`; nie przypisujemy automatycznie dat bez znanej daty startu źródła.

**PDF po opłacie:** generujemy i wysyłamy także dla `pending_activation`. Zawiera imię i nazwisko posiadacza, dane planu i komunikat „Ważność rozpocznie się przy pierwszej wizycie w klubie”; **nie zawiera fikcyjnych dat**. Dla opłaconego przedłużenia ze znanym przyszłym okresem PDF pokazuje rzeczywiste daty. Nie wymagamy automatycznej drugiej wysyłki PDF po aktywacji; ewentualne późniejsze pobranie aktualnego PDF może uwzględniać ustalone daty. Błąd e-maila nie cofa zakupu ani nie tworzy nowego karnetu.

**Granica stanów:** `orders/payments: paid` ≠ `memberships: active`. Statusy UI obejmują `awaiting_payment`, `pending_activation`, `scheduled` (przedłużenie) i `active`, a także `expired`/`exhausted` w odpowiednim kontekście. Faktyczną aktywację i wejście do klubu zapisujemy jako **różne zdarzenia**; odliczenie wejścia z karnetu limitowanego wymaga osobnej świadomej akcji, nawet jeśli odbywa się podczas tej samej wizyty.


## 8. PDF generation, storage and email

- A purchased membership PDF is required for guest and registered purchases, third-party purchases and renewals.
- Generate and queue dispatch **after successful payment confirmation**, including when membership validity starts in the future. For reception sales: after payment has been confirmed by authorized staff.
- PDF contains only the holder's **first name and last name** as personal data, plus club, plan and entry allowance where relevant. For a pending first visit it shows the activation condition instead of unknown dates; for known scheduled renewals it shows real dates. No phone/email in the PDF body; delivery address belongs only to mail transport metadata.
- Generated membership PDFs are **private**, not on the public CMS/media disk. Do not serve using predictable public filenames, direct storage URLs or unauthenticated order IDs.
- For authorized download use a controller with Policy checks, or a short-lived single-document signed URL with explicit scope and expiry. Disable public indexing and apply suitable cache headers (`private, no-store` where necessary).
- Email delivery jobs use a durable delivery record (status/attempts/last error) and bounded retries with backoff. Manual resend is administrator-only and audited. A retry is never an order or payment retry.
- Do not put unnecessary PII in e-mail subjects, application logs or queued exception text. Restrict generated PDF storage and backups; retention/deletion period is OPEN and requires policy/legal confirmation.
- Mail systems can be at-least-once: control duplicate dispatch through idempotent delivery tracking and concurrency locks; do not promise exactly-once external email delivery.

## 9. CMS security

### 9.1 Rich text and HTML

- CMS content may contain formatted HTML. Apply **server-side allowlist HTML sanitization** before storing or before rendering (define one canonical boundary and test it); allow basic formatting and safe links, prohibit scripts, event attributes, dangerous URL schemes, iframes and arbitrary embedded HTML.
- Vue must not render arbitrary content through `v-html` except fields known to have passed the approved sanitizer. Never trust HTML sanitization on the client alone.
- Set appropriate CSP and security headers after testing Inertia/Vite needs; do not weaken CSP with unrestricted `unsafe-inline` in production.

### 9.2 Image upload / removal

- Every image belongs to one CMS placement only. Validate file size, extension **and verified file content**, allowed image type, dimensions and safe processing; generate unpredictable stored names, no user-supplied paths.
- Reject SVG or other active content by default unless a separate sanitization pipeline is explicitly approved. Re-encode raster images when practical and strip metadata when unnecessary.
- Separate public CMS assets from private PDFs and backups. Public media contains no customer documents.
- On remove: authorize delete, delete the DB reference/record transactionally, then delete the physical file after commit; failed disk removal is logged and retried. Avoid deleting file first and leaving broken DB links.
- Prevent path traversal and avoid passing arbitrary filesystem paths from request data.

**Implemented — TASK-012 (2026-11-16):** admin media mutations/preview require an active verified administrator, server policy/gate, CSRF and throttling. SVG, invalid/spoofed MIME, oversized files and excessive image dimensions are rejected using actual `finfo`/`getimagesize`; allowed JPEG/PNG/WebP/AVIF are stored privately with UUID filenames and MIME-derived extensions. Client path/disk/owner fields cannot set storage metadata. Publication-aware public reads remain separate from admin draft previews, with fixed Content-Type, nosniff and no-store. Image placement is checked under row locks across all five CMS modules; unique asset-owner pair and existing FKs complement model lifecycle guards. Raw/base SQL is excluded from these application guards and must not mutate media references. Concurrent MySQL claims are tested with two independent processes: exactly one succeeds. Required current-image IDs reject stale replace/delete requests. Published regulation images cannot be overwritten or removed.

Asset retirement and safe audit events commit atomically with content changes; physical deletion is after commit and retains a durable outbox on failures, including queue-dispatch failure. Cleanup never deletes paths outside private `cms/` or files with a live asset row; retries are idempotent and do not republish removed content. A staged upload intent recovers interrupted/rolled-back uploads. Logs/job exceptions contain only internal deletion IDs, attempt counts and generic failure/type information, without original filenames, storage paths or contact values. Operate both queue worker and scheduler; `cms:retry-media-cleanup` requeues up to 100 due intents per minute. The reusable upload component has server validation feedback, progress, disabled processing states and delete confirmation; complete editor pages are subsequent tasks.

**Homepage editors — TASK-013 (2026-11-16):** all homepage CRUD/publication/move routes require auth, verified e-mail, active-admin gate and a section-specific policy; business actions repeat policy authorization. Only known `HomepageSection` enum values resolve models. Form Requests validate field lengths, actual image data, local links, visibility and revision/current-image tokens; client media IDs, storage fields and arbitrary sort positions are not assigned. Plain descriptions are Vue-escaped, and public publication filtering is unchanged. List mutex/revision rows serialize concurrent empty-list creation and reordering across different users; stale submissions fail instead of restoring a previous order or image. The server derives the entire order including hidden items, and applies changes with audit in one transaction. Shared media routes follow the same lock order. Preview/read/write throttles have separate prefixes so viewing images does not exhaust mutation capacity. Local image blob previews are revoked on changes/unmount. Deletion needs confirmation, supports keyboard/Escape/focus restoration, removes public references immediately and leaves physical cleanup to the durable after-commit mechanism. Raw/base SQL remains outside application guards and is prohibited for editor mutations.

**News implementation — TASK-014 (2026-11-18):** news CRUD/publication routes and business actions require an active verified admin policy, CSRF and existing separate content read/write throttles. Input is allowlisted, creator/updater IDs and slug are server-controlled, while row locks plus revision/current-cover tokens protect concurrent writes (tested with independent MySQL processes). DTOs omit paths/author IDs; admin lists do not fetch body. A strict HTML5 native-DOM parser rebuilds only known tags and escaped text, discarding all source attributes except a separately validated HTTPS/local href and a constant rel. Active/foreign subtrees, embeds, images, styles and event attributes are rejected/removed, with size/node/depth budgets; empty sanitized bodies cannot be saved. Both save and public/editor read paths clean HTML, so legacy raw values never reach `v-html`. Paste/drop use plain text in the editor. Sanitizer tests cover encoded/control-character protocols, unsafe hrefs, SVG/MathML mutation payloads, namespace/attribute allowlists, literal HTML text and idempotence. Public details/images enforce publication at read time, including future/hidden content. Jobs/file cleanup and audit remain transactional/after-commit as appropriate; audit retains actor and field names without body/paths. Stable slugs prevent title edits from silently moving public URLs. Publication date input rejects ambiguous/nonexistent Warsaw instants rather than selecting an undocumented offset.

### 9.3 Published content, regulations and prices

- Public routes show only published/visible records. Drafts, previous regulation versions and hidden records are admin-only.
- Regulation publication records immutable versions; an order references the exact accepted version and acceptance timestamp. Historical versions must not be rewritten in place.
- The price list is sourced from `membership_plans`; plan edits require admin authorization and audit. Checkout always uses server-side plan state and order snapshot, not formatted CMS HTML.
- The max-three featured-plan rule should be validated server-side with concurrency protection where applicable.

## 10. Audit log and observability

**Required for critical actions** (confirmed `ADM-010`): staff manual sales, membership assignments/adjustments, entry redemptions, plan/pricing changes, payment state transitions, regulation publication, employee creation/role/suspension, admin PDF resends and relevant settings changes.

Recommended audit record: `actor_type`, `actor_id` (nullable for system/provider), `action`, `subject_type`, `subject_id`, `old_values`, `new_values`, `created_at`, optional request/correlation ID, channel and relevant device/IP metadata only as justified by retention policy.

- Redact secrets, credentials, passwords, reset tokens, payment secrets and unnecessary personal details from old/new values.
- Persist the audit record together with the critical database operation in the same transaction (or durable outbox where atomicity otherwise cannot be achieved).
- Audit entries are append-only for the application roles; full audit viewer is admin-only. Database administrators may still have operational access: protect at infrastructure level through permissions, backups and monitoring.
- Failed authorization attempts and payment signature failures should be logged with safe context and request identifiers, not raw payloads containing PII.
- Security and operational logs are subject to defined retention, role-restricted access and monitoring. Alert on unusual admin operations, payment verification failures, repeated login failures and delivery errors.

**Implementation — TASK-010 (2026-11-13):** the shared `RecordAudit` writer requires an active transaction on the application's default connection, an explicit persisted staff actor or explicit system `null`, a positive subject identifier and a registered `AuditAction`. Business actions retain responsibility for authorization and use the same connection/transaction for their mutation. The employee adapter now delegates to this writer. The current catalog contains the five implemented employee events; future domains must deliberately register events, subject mappings and typed safe summaries with tests. `AuditPayload` drops unknown/nested values and all raw contact/credential data, validating even allowlisted value types. Optional correlation context accepts only a UUID; arbitrary request/IP/body fields are excluded. Actor role is snapshotted at write time; the viewer's optional name comes from the current account and is not a historical name snapshot.

`/admin/audyt` requires active, verified admin access and `AuditLogPolicy::viewAny`. All roles, including administrators, are denied policy-level audit creation/edit/deletion through web resources, and no mutation route exists. The reader paginates 20 entries ordered by append ID, eager-loads actor names without contact data, and presents only sanitized summaries (also for legacy rows), omitting raw JSON and unknown event/subject strings. The UI escapes actor text and formats UTC instants in `Europe/Warsaw`. Model hooks plus `AuditLogBuilder` reject standard bulk updates/deletes, upserts, counters, truncation and event-muted model mutations. These are application safeguards: raw `DB`/base-query/SQL and privileged DB administrators remain outside them. Production must use separate migration credentials and a runtime account with only `SELECT`/`INSERT` on `audit_logs`, without database-wide grants that reintroduce UPDATE/DELETE/DDL rights. This deployment prerequisite is documented, not automatically applied. Retention, anonymization and tamper evidence against DB administrators remain separate concerns; no new legal policy is assumed.

## 11. Privacy, retention and backups

**Public read implementation — TASK-011 (2026-11-16):** only explicit published DTOs reach public pages. News requires a nonfuture publication timestamp; hidden/missing detail and gallery categories return 404. Current regulations select the highest published version, without leaking drafts/archive bodies. Stored HTML is converted to plain text and Vue-escaped, including decoded entities; server-side rich-text sanitation/editing remains subsequent CMS work. CMS images stay on private `local` storage and route through publication checks, safe `cms/` paths, allowed raster MIME and actual MIME equality; responses have `nosniff` and `private, no-store`. No storage path, disk, upload actor or author IDs are included in image/content DTOs. Unsafe tile destinations and map URLs are omitted/replaced with a safe public route; contact hrefs are derived only from validated email/international phone data. This task exposes no upload/write endpoints, and does not claim completion of global media placement ownership (TASK-012). SEO fallback is escaped into initial Blade HTML with matching Inertia head keys; it does not execute body HTML or add an SSR deployment. Reference contacts/legal text/prices were not treated as approved business data. The explicit rejection of reference contacts also removes them from account-activation fallback/footer; actual settings remain unset pending the owner's replacement data.

- Data minimization: staff search shows only holder identity and membership context needed at reception; no global unrestricted export.
- Privilege separation for administrative database access, application credentials, backups and operations tooling.
- Encrypt transport via TLS; encrypt backup/media storage where supported. Use restricted filesystem permissions and secret rotation.
- Apply access controls to database backups and secure offsite copies; test restore procedure periodically.
- Decide retention periods, deletion/archival handling, legal bases and incident response with the data controller before production. **Do not claim GDPR compliance solely on the basis of this technical design.** Audit history and purchase records may have different legal retention obligations.
- If an account is disabled/deleted, avoid indiscriminate deletion of immutable order snapshots or audit entries; follow an approved retention/anonymization policy.

## 12. Deployment and operational hardening

- Use production `APP_ENV=production`, `APP_DEBUG=false`, a strong unique `APP_KEY`, strict file permissions and no `.env` in web root or git.
- Separate production and staging keys/accounts for Przelewy24, mail, sessions and databases.
- Protect queue workers and Laravel Scheduler with separate least-privilege runtime credentials; monitor failed jobs and retries.
- Set security headers (HSTS when TLS configured end-to-end, `X-Content-Type-Options: nosniff`, clickjacking prevention, CSP suited to deployed assets) and a conservative CORS policy (same origin by default).
- Dependencies are pinned by lockfiles; enable dependency vulnerability checks and secret scanning in CI. Keep Laravel and frontend dependencies supported and patched.
- Apply rate limits to login, password reset, registration, public checkout, staff searches and any temporary document link endpoints.
- Do not run arbitrary migration/seed commands from browser-accessible operations.

## 13. Required security tests (Pest / integration / E2E)

| ID | Test | Expected result |
|---|---|---|
| SEC-001 | Guest opens customer/admin/staff endpoints | Redirect/401/403; no data disclosure |
| SEC-002 | Customer requests another user's membership/order by changed ID | 403/404; data not loaded |
| SEC-003 | Registered user claims guest purchase using same phone/email | No linking or unauthorized access |
| SEC-004 | Staff calls admin settings, price or employee APIs directly | 403; no DB mutation |
| SEC-005 | Suspended staff sends request using old session | Request rejected |
| SEC-006 | Every role tries to change own role/status via profile payload | Fields ignored/rejected; privilege unchanged |
| SEC-007 | Duplicate normalized phone/email during registration under race | Database constraint blocks duplicate |
| SEC-008 | Seeder run twice; collision with existing non-admin email | No duplicate, takeover or password overwrite |
| SEC-009 | Forged/altered/replayed Przelewy24 notification | No unauthorized payment confirmation or duplicate membership |
| SEC-010 | Two workers process same confirmed payment concurrently | One paid transition, one membership, one logical PDF delivery |
| SEC-011 | Failed email followed by retries/resend | Payment/membership unchanged; audit/attempt recorded |
| SEC-012 | Customer or guest guesses private PDF URL/ID | No access without authorization or scoped token |
| SEC-013 | Malicious CMS HTML with script/event attribute/unsafe href | Sanitized; no executable payload in public view |
| SEC-014 | Malicious upload (wrong MIME, oversized, SVG, path traversal) | Rejected; no executable public file |
| SEC-015 | Two employees redeem last entry concurrently | Exactly one redemption; balance remains zero |
| SEC-016 | Employee changes plan price / regulation / global settings | 403; audit-safe rejection |
| SEC-017 | Admin updates plan or staff role; employee redeems entry | Correct actor/time/change recorded in append-only audit |
| SEC-018 | Online checkout without accepted regulation version | Cannot proceed; specific published version saved when accepted |
| SEC-019 | Search phone shared by multiple holders | Distinct records; no linking by phone; access limited to staff/admin |
| SEC-020 | Attempt to download hidden CMS drafts / old regulation via public route | Not exposed unless explicitly published |
| SEC-021 | Unauthorized or repeated first-visit activation | Customer denied (403); unpaid pass denied; repeated/concurrent activation cannot change dates; staff/admin audit recorded |

Test user-visible validation messages and failed states in Inertia pages. CI should block merge on failing critical tests and static checks.

## 14. Traceability and implementation checklist

| Security concern | Confirmed requirement / decision |
|---|---|
| Unique account identity, no guest merge, profile updates | `ACC-007`–`ACC-013`, `OD-05` |
| Separation of purchaser and holder | `ACC-005`, `BR-001`, order snapshot requirement |
| Staff search and limited permissions | `STF-001`–`STF-006` |
| Employee lifecycle, CMS and audit | `ADM-005`–`ADM-010` |
| Plan snapshot, payment confirmation, delivery | `PLN-005`, `ORD-001`, `OD-03`, `NTF-002`–`NTF-003` |
| Regulation version and protected CMS | `CMS-OD-03`–`CMS-OD-05` |
| Date and entry integrity | `OD-01`, `OD-02`, `E2E-04` |
| First-visit activation | `ADR-001-activation` — **CONFIRMED 2026-11-05** |

**Before implementation:** authorize every action, scope every object lookup, validate server-side, protect critical writes with transactions/unique constraints, record audit and add automated tests. Separate public CMS assets and private PDFs, and do not add business permissions for OPEN decisions.

## 15. Open items before production

1. **ACT-01 ACCEPTED:** implement staff/admin first-visit activation with audit. Pending PDF has no unknown dates; no longer a blocker.
2. **OD-04** — define refunds, corrections and cancellations before implementing privileges and payment transitions.
3. **OD-07** — decide minors/family legal flows and any additional authorizations.
4. **OD-09** — define scope, authorization and controls for sensitive exports.
5. **OD-11** — approve retention and deletion schedules for customer data, PDFs, audit and backups.
6. Confirm production deployment architecture, email provider and operational secret management before go-live.

---

**AI SDLC gate:** `security.md` can guide account/CMS hardening and payment integration design immediately. Treat only the remaining open business policies as implementation blockers for their respective features, not for the whole project.

### TASK-015 — Gallery controls (2026-11-18)

Gallery routes and business actions require an active verified administrator through middleware and GalleryCategoryPolicy; employees/customers are denied. Server validation covers category ownership/existence, image uploads, current media ID, visibility, movement direction and revision. Mutations use CSRF, the existing CMS rate limits and a common gallery row lock/revision to reject stale saves, including generic media replacement/removal. Content/media/audit writes are atomic; physical deletion uses the existing post-commit retry lifecycle. Public gallery file access requires both a published photo and published category; hiding either revokes direct public access. DTOs and audit diffs omit storage paths, upload filenames and editorial content. No per-photo HTML/editorial descriptions or shared assets were introduced.

### TASK-016 — Regulation publication and immutable history (2026-11-18)

All regulation admin pages/writes and direct business actions require an active verified administrator. Mutations validate revision/body/upload/current media, use CSRF/rate limits and atomic audit. A singleton mutex serializes draft numbering and publication, rejects concurrent stale submissions and also covers shared media endpoints. Server-owned publication timestamp, version and author cannot be supplied through the editor. Published versions cannot be altered/removed via normal model, quiet or bulk Eloquent operations, including image replacement/removal; bypass writes through SQL/base builder are forbidden. Only the current published version and its image are public; drafts and historical images require admin authorization. Reused HTML sanitizer applies at write/publish/read boundaries; public/editor DTOs omit raw legacy HTML and storage details. Previous records and owned images are retained without rewriting history.

Checkout consent is not yet connected: no order/checkout code exists before TASK-019/022/030. Those tasks must enforce acceptance of a specific published version, persist its ID and acceptance instant atomically with the order, keep marketing consent separate, and test that later publication cannot change the version accepted by an earlier order. This requirement is confirmed by OD-10/CMS-OD-03 and is not considered validated by CMS-only tests.

### TASK-017 — Club settings and schedule editors (2026-11-18)

Contact/hour and class type/slot routes, queries and direct business actions require an active verified administrator through middleware and ClubSettingPolicy. Server validation limits fields, validates seven distinct weekdays and positive local intervals, normalizes contact details, restricts maps to HTTPS without embedded credentials/control characters and checks type existence. Write routes use CSRF and existing CMS read/write quotas. A singleton revision lock serializes all writes before related records, prevents lost updates/duplicate singleton inserts and atomically records a safe audit; stale clients receive a reload message. Audit stores actor/field names without contact values, descriptions or instructor names. Both slot and parent type must be published for public visibility. Deleting a type with any slots is blocked rather than cascading. All new text is rendered through normal Vue escaping, and DTOs omit unrelated metadata. No remote map fetching or executable HTML/embed support was added.

**Confirmed schedule visibility follow-up (2026-11-20):** an admin-only revision-checked toggle controls `club_settings.is_schedule_visible`. Public navigation receives the flag and the server returns 404 for a hidden `/grafik`, including direct requests by a logged-in administrator; administration remains available on its protected routes. Existing class/slot publication flags and contact data are preserved. Restoring the switch restores the public page. Audit records the actor and changed field only.

### TASK-018 — Integrated CMS review (2026-11-20)

Cross-module tests now exercise draft publication boundaries, direct image visibility, hide/restore, independent owned-media deletion, post-commit file cleanup, audit actor, contact/hours and schedule switches, and employee/customer denial across all CMS roots. Existing module tests continue to cover revision locks, stale media references, sanitization, suspended sessions, rollback and cleanup retries. Legacy news cannot become published if sanitization leaves no text; failure preserves revision, publication instant and audit. Hiding remains available. Published regulations remain immutable. Browser review covered seven CMS indexes/forms and eight public pages with no JS exceptions. Pricing/featured-limit/history assertions await the actual plan/order modules (TASK-019/020/022); order consent binding awaits TASK-022/030 and is not represented as completed by CMS tests.

### TASK-028 — Payment registration boundary (2026-11-24)

The internal P24 initiation action requires a committed pending online order, immutable price/currency snapshot and recorded regulation consent. Account purchases require the persisted active purchaser; holders and unrelated admins cannot initiate someone else's payment through this boundary. Explicit NULL denotes trusted guest checkout, whose future HTTP caller must prove scoped guest access. No public payment route is added by TASK-028.

Credentials come only from configuration and are absent from model serialization, audit and safe transport exceptions. Sandbox is the default and integration is disabled until configured; live traffic additionally requires the production app environment and an explicit flag. HTTPS hosts are fixed to the provider; redirects are not followed by the HTTP client. URLs use validated configured HTTPS values. Basic authentication uses POS ID and API/report key; the CRC signs the ordered registration fields with SHA-384 according to the [official REST contract](https://developers.przelewy24.pl/yaml/en_documentation_1.0.yaml). Only required purchaser email is transmitted as personal data, without optional holder/name/phone fields. Provider regulation acceptance is not inferred from club consent.

A committed unique session precedes HTTP. Tokens are encrypted with `APP_KEY` and hidden; computed redirect paths use fresh persisted pending payment data and encoded token segments. Safe system audits follow purchaser authorization. Order row locks serialize reservation, and the remote call runs outside DB transactions. Known rejections permit bounded new attempts; uncertain outcomes prevent another POST until reconciliation. Finalization preserves intervening confirmed state. Return URLs cannot confirm payment, issue passes or activate memberships; authenticated provider verification remains TASK-029. Contract and concurrency tests use mocked HTTP, with no real operator request or production credentials.

### TASK-029 — Signed callback and verified paid transition (2026-11-24)

Only `POST /payments/przelewy24/notification` is registered outside the browser middleware group. It has a dedicated 120/minute per-IP throttle and does not depend on cookies, CSRF, authentication, suspended sessions or Inertia. Other browser mutations retain their existing protections. The controller accepts JSON up to 8192 bytes; strict integer/string validation and SHA-384 verification use raw content to preserve signed whitespace/Unicode. All prescribed notification fields participate in a constant-time signature comparison. Unknown sessions, mismatched merchant/POS/configuration, altered amounts/currency, conflicting transaction IDs and failed/cancelled contexts are rejected before outbound verification. Neither body fields nor response details are reflected back or logged.

Verification uses fixed HTTPS provider hosts, Basic authentication and the documented verification checksum. No secret or notification payload appears in diagnostic exceptions. Unexpected responses/timeouts do not prove payment failure. A matching authenticated session lookup with completed state can recover already-verified remote payment; unpaid, missing, mismatched and returned states cannot issue a pass. Provider transaction identity is reserved before HTTP and protected by a namespace-aware unique index. Durable attempt metadata and fixed error codes support retry without a new registration or browser override.

Order/payment locks serialize the atomic paid transition and one membership, outbox entry and audit. Renewal root locking follows existing activation/entry/renewal order. Repeated notifications and concurrent operational reconciliation preserve confirmed state and cannot create another pass. Local failure after remote verification can be recovered by lookup; no external request is made while holding database locks. Initial activation remains separate. The CLI reconciliation action is trusted operational code, never an unscoped browser mutation; it handles a maximum of 100 existing sessions per invocation, is not automatically scheduled and requires secure server access/configuration. Failed-state/cancellation/refund policy remains OPEN; returned or inconsistent payments require review. Actual sandbox testing and operational recovery setup are required before enabling live sales.

### TASK-030 — Browser checkout and guest access (2026-11-24)

The checkout uses existing web CSRF, session and suspension middleware without requiring account registration or inventing a minors/extra-consent policy. Form Requests and domain actions validate submitted data, immutable prices come from locked server catalog snapshots, and a specific current regulation version is required. Only trusted session identity links purchaser/self-holder accounts. Informational services remain outside purchase products. Fields for arbitrary prices, roles, account IDs, source membership IDs, provider status and PDF recipients are rejected. Payer email length is checked before saving, without truncation.

Server-issued UUID form grants are bound to session/account context, expire after two hours and are capped at 20. A unique immutable UUID and keyed digest on orders prevent duplicated or changed-intent submissions even after a committed order's HTTP response is lost. POST retries preserve the existing price/terms. Session blocking and catalog/order locking complement browser submitting states. No contact matching, guest-account merging or public order-reference authorization is introduced. Owner-only account access and original-session guest grants apply equally to status, retry and return endpoints; mismatches return 404 without leaking order contents. Checkout state is private/no-store with no-referrer/noindex and encrypted Inertia history.

Registration uses the existing pinned P24 host/token encoding; return links contain a server-selected order reference and are length checked. Browser return never verifies or marks payment paid. Unknown outcomes cannot create another registration; confirmed status derives from the server. Checkout is disabled while configuration or regulation is unavailable. No production dummy payment/verification route exists. Browser test helpers reject non-testing/non-disposable DB configuration and expose fake data only in a separately started loopback-bound test server. Chrome intercepts provider navigation; backend HTTP is faked, with no real operator or email call. Actual sandbox acceptance remains a pre-release gate.

### TASK-031 — Private membership PDFs (2026-11-24)

PDF download is restricted to existing scoped checkout access or a fresh persisted user authorized by `MembershipPolicy::downloadPdf` (own purchaser/holder, or active verified staff/admin). Guest contact matches and later account registration never grant access. Guest checkout route retains original-session expiry/ownership checks; the general membership route requires auth, existing suspension middleware and server-side policy. Both are throttled. Pending/failed/mismatched payment evidence blocks generation even if a cached path exists. The controller accepts an order reference or membership ID, never a file path. Downloads use a fixed non-personal filename and private/no-store, no-referrer, noindex and nosniff headers.

Artifacts use a dedicated private local root outside served/public storage, private visibility and validated per-delivery directories with UUID filenames. Default disk changes cannot publish them; no temporary public URL or symlink is generated. Renderer input is an explicit DTO excluding phone/email, purchaser data and internal notes. Names/plan/club text is Blade-escaped, including malicious markup. The Dompdf renderer fixes remote access/PHP/JavaScript off, allows no resource protocols and limits local resource access to bundled font files. PDF metadata uses a generic title/author. UTC transaction state and stored Warsaw business dates are not inferred from browser/payment redirect timestamps.

Generation is an internal after-commit boundary; on-demand GET only caches an already paid document and cannot send mail, charge, issue or activate. Local failures and concurrent workers preserve one existing membership/outbox and referenced artifact. Failed-attempt cleanup checks DB references before deleting only that attempt's new file. Missing files can be regenerated; retention, erasure and crash-orphan cleanup policy remain OD-11/operational work. No user-visible arbitrary resend, export, refund or claiming route was added.

Dependency audit on 2026-11-24: Dompdf 3.1.6 and its four newly added dependencies had no reported advisories. `composer audit` returned 18 advisories affecting 8 unchanged pre-existing packages (Laravel, Symfony components and web-auth). Existing package versions were not changed as part of PDF implementation; those findings require a separate dependency update/review before release. This task does not claim a clean dependency audit or production readiness.


### TASK-032 — Queued PDF delivery and administrator resend (2026-11-25)

Only fresh active, verified administrators may inspect or request delivery retries. Routes retain auth, CSRF, suspension checks and throttles; POST additionally requires explicit confirmation and a request UUID. The action rechecks a locked persisted actor and confirmed original order. Recipient, holder, status, paths and actor cannot be supplied by the client. List props mask addresses and omit private paths/tokens. Resend is audited and idempotent without overwriting prior successful delivery history.

The dedicated SMTP mailer prevents default log transport from disclosing PDF contents or contacts. Jobs persist IDs/counters only; logs use fixed error codes and delivery IDs, excluding transport exception messages. Messages have a generic body and a private PDF attachment, with no public URL. Existing private PDF validation remains authoritative. Database queue dispatch happens after commit and SMTP outside transactions. Duplicate jobs are suppressed through delivery locks, attempt counters and processing-token comparison. Interrupted/uncertain completion requires manual review instead of automatic SMTP replay. Transport acceptance is not proof of inbox delivery; exactly-once SMTP cannot be promised.

Operational setup requires configured SMTP, supervised database/default worker (job timeout 60s, SMTP timeout 20s, queue retry-after 90s), minute scheduler and shared private PDF storage. Tests use fakes/array transport and isolated databases; no live emails or payments were attempted. Actual SMTP acceptance and outstanding retention/dependency review remain deployment checks.


### TASK-033 — Purchase results and personal history (2026-11-25)

Personal list/detail require authenticated verified access, suspension middleware, throttling and explicit purchaser-ID query scoping. Detail also checks a fresh persisted actor through `OrderPolicy::view`; foreign/guest/holder-only orders return 404, including for administrators. No raw model, purchaser/holder contacts, provider tokens/sessions, private PDF paths or consent bodies are serialized. Pages use encrypted Inertia history, private/no-store, no-referrer and noindex headers. Personal purchase links expose no new public authorization; membership PDFs retain their existing independent checks.

Payment results are derived only from persisted server evidence. Forged success/cancel return parameters cannot mutate or prove payment, issue a membership or start its validity. Known terminal attempts permit the existing scoped CSRF-protected payment POST within its existing cap; uncertain outcomes block new registrations. Replayed callbacks and repeated retry requests still use the original order and existing atomic issuance boundary. History retains expired and exhausted passes without enabling guest/account merging, arbitrary exports, refunds or cancellation mutations. Browser tests operate only against disposable SQLite fixtures with fake P24 and array mail transport.


### TASK-034 — Operational diagnostics and recovery preparation (2026-11-25)

`sales:diagnose` is a trusted server CLI read-only report, not a browser endpoint or external health probe. It bounds each payment/delivery/missing-issuance section to 1–100 rows and can scope all sections by a validated order reference. Its explicit DTO excludes contacts, provider sessions/tokens, credentials, file paths and raw error/exception strings. It performs no provider/SMTP request, job dispatch, PDF generation or financial mutation. Configuration/path checks do not prove connectivity, credential validity, worker/scheduler operation or inbox delivery.

The recovery procedure and sandbox setup are in [testing-strategy.md, section 17](../development/testing-strategy.md#17-task-034--procedura-odzyskiwania-i-odbiór-sandbox-p24). Existing reconciliation checks the original provider session and never registers a replacement charge for an ambiguous outcome. Existing delivery recovery preserves immutable successful history and uses explicit audited administrator confirmation for a new request. Direct SQL state/counter resets, broad failed-job replay and disabling signature checks are excluded. Registration (3 attempts), delivery (5 attempts with backoff), lease (180 seconds) and bounded CLI batches retain their implemented limits; no refund/cancellation rule was invented.

Deterministic recovery tests use fake HTTP, array mail, private test storage and an actual database worker. The local diagnostic found no usable P24 configuration. The owner requested setup instructions because no separate public-HTTPS sandbox environment is ready; actual P24 callbacks and test SMTP receipt remain a separate pending acceptance gate. No production configuration, data, traffic or email was changed.


### TASK-035 — Staff holder lookup and reception operations (2026-11-26)

`/recepcja/karnety` routes require auth, verified email, active-account middleware and staff-panel role gate. Each controller read/store checks a fresh persisted actor through the membership staff policy; mutation Form Requests and existing actions recheck authorization. Customers/guests/unverified/suspended staff cannot access holder data or mutate sales. Lookup uses an exact normalized phone sent by CSRF-protected, throttled POST; its validated filter remains in the session, not URLs. No filter means no directory. Results are paginated purchases, without deduplicating guest holders by contact/name; registered account selection is explicit and applies only to a new order.

Staff DTOs expose only operational holder contact, purchased terms/state, protected links and dated entry/activation actor labels. They omit purchaser contacts from lookup/details, provider identity/tokens, storage paths, request UUIDs and raw models. Personal data pages use encrypted Inertia history, private/no-store, no-referrer and noindex. Registered profile contacts are provided only for an explicitly selected new-sale form; past guest records are never claimed or reassigned.

Receipt creation uses the existing actor/UUID/catalog-revision action and never implies money received. Separate confirmed receipt payment calls the existing cash/card transaction boundary. Activation and entry use require distinct confirmations; entry UUID replay is idempotent, and existing database locking/constraints protect the final entry. UI flags are guidance; actions remain authoritative for unpaid/future/expired/exhausted/invalid states. Dates, balance, actor, prices and paid status cannot be supplied by the client. No external terminal charge, refund/correction policy or unsupported renewal behavior was introduced.


### TASK-036 — Personal membership panel (2026-11-26)

`/moje-karnety` and its numeric-ID detail require authentication, verified email, active-account middleware and read throttles. Queries use explicit persisted holder ID or order purchaser ID; contacts/names/query-supplied user IDs never grant ownership. Detail additionally checks a fresh persisted actor through `MembershipPolicy::viewOwn`. This policy has no staff/admin bypass; operational access and PDF policy remain separate. New registration does not claim or reassign earlier guest history.

Customer DTOs contain holder display name, plan/state, known dates, remaining entries, purchase timestamp and scoped detail/PDF links. They omit contacts, purchaser identity, prices/payment methods/provider references, storage paths and raw models. Customer entry history is scoped to the authorized membership and paginated, exposing only date and recording staff display name; arbitrary audit diffs and private staff resources are not exposed. Pages use encrypted Inertia history, private/no-store, no-referrer and noindex headers. Reads/downloads cannot activate, redeem, confirm payment or send mail. Existing private PDF checks remain authoritative.


### TASK-037 — Administrator sales, scoped audit and delivery navigation (2026-11-26)

`/admin/sprzedaz` list/detail/search require auth, verified email, active-account middleware, admin-panel gate and a fresh persisted actor authorized by `OrderPolicy::viewSales`. Employee/customer/suspended/unverified access is denied. Audit read authorization now also reloads the actor, so a cached administrator session cannot bypass persisted role revocation. Existing audit immutability and audited PDF resend remain unchanged.

Sales filters validate channel/method/order-state enums and bounded positive account/root/page identifiers. Exact normalized purchaser/holder phone and order-reference search use CSRF-protected throttled POST with session state; contacts never enter query URLs. History uses explicit holder/purchaser account IDs or membership renewal-root links; no guest identity deduplication or claiming is introduced. Explicit account/root histories ignore a stale contact filter so changed profile contacts cannot truncate their history.

Sales list omits contacts; authorized detail separates purchaser/holder contact snapshots and receipt actors. Payment DTOs expose only internal ID, status, method, amount and confirmation actor/time, excluding sessions, tokens, merchant credentials, raw failures and private paths. Scoped audit accepts a validated existing order reference and groups predicates by subject type plus the exact order/payment/membership/delivery IDs. Delivery scoping likewise follows membership/order links. Audit payloads keep the existing whitelist/redaction, and recipients remain masked in delivery views. All three views use private/no-store, no-referrer, noindex and encrypted Inertia history. Reads perform no issuance, payment verification, activation, entry decrement or external calls.

No new cancellation/refund/correction/export authority is inferred from an administrator role. Operational changes still use existing reception actions and explicit resend confirmation; SMTP uncertainty rules remain authoritative. Test browser traffic uses disposable fixtures and fake provider/array mail transport.


### TASK-038 — Administrator aggregate dashboard (2026-11-26)

Dashboard retains auth/verification/admin middleware and now authorizes a freshly loaded actor through `OrderPolicy::viewSales`, denying role-revoked existing sessions. Date filters validate exact calendar dates and nondecreasing ranges; invalid input uses Polish inline errors. Responses use private/no-store, no-referrer, noindex and encrypted Inertia history. Aggregate SQL and a bounded recent-order DTO expose no contacts, provider tokens, settings, PDF paths or raw models.

Read-only counts derive from persisted confirmed payment evidence and Warsaw business dates; browser flags cannot affect them. No membership/date/payment mutation or external request is performed. Stored money remains integer grosz, SQL totals are converted without floating point and only formatted labels reach the client. Guest contacts are not used to invent a customer identity/count. No export, refund or correction authority is added, and external TASK-034 acceptance remains separate.


### TASK-039 — Release regression and dependency maintenance (2026-11-26)

Composer audit initially reported 26 advisories across nine installed packages. Updated existing dependencies only: laravel/framework 13.44.1; symfony/http-foundation, http-kernel, mailer, mime, routing, serializer and yaml 8.1.12; web-auth/webauthn-lib 5.3.17. The subsequent Composer audit reports no advisories and npm audit reports zero vulnerabilities. This is a dependency-audit result, not proof that every application vulnerability is absent. Upstream examples: [Laravel advisory](https://github.com/laravel/framework/security/advisories/GHSA-63hm-g96r-2m2q), [WebAuthn advisory](https://github.com/web-auth/webauthn-framework/security/advisories/GHSA-rxc4-cg58-jrpw). Previous audit snapshots in this document are historical.

CI fails on dependency audit findings and runs the isolated Chrome scenario after its existing quality/MySQL suite. Fixture endpoints are absent from ordinary application routing, with explicit regression tests. The browser runner fixes its disposable SQLite database, session files, fake gateway and array mail transport; checks exclusive ports and a process lock; and stops only its own server/container. New browser paths exercise stored HTML sanitization, own-profile persistence, exhausted passes and suspension of an already authenticated employee by a separate administrator session using the normal CSRF-protected endpoint. No production payment or email was attempted. Hosted CI and external sandbox/SMTP acceptance still require their own evidence.


### TASK-040 — Hosting preparation (2026-11-26)

The owner selected PHP hosting with a control panel; The Camels was subsequently named; actual package/panel after the announced move to LH.pl and runtime access are not yet confirmed. See [hosting runbook](../operations/hosting-php.md). `deployment:check` reads configuration and filesystem metadata only, returns fixed pass/fail keys and omits secrets, contact values, hosts, paths and exception text. It opens no database connections, performs no HTTP/mail/queue calls and writes no probe files. Its result is configuration evidence, never permission to enable live payments or proof of successful backup, SMTP, worker, HTTPS or callback operation. Both staging and production must use separate database/storage/keys, with strict P24 mode/origin checks.

Backup restore instructions require an isolated destination with outbound SMTP/P24 blocked and all consumers stopped, because restored queues and the dedicated PDF mailer can otherwise send messages. The local synthetic rehearsal uses a separate networkless MySQL container, fixed fictional data, private temporary files and cleanup; it does not touch application databases or prove restoration on the hosting provider. Retention/RPO/RTO and production approval remain operator/legal decisions.


### PayU provider correction — 2026-11-30

The owner explicitly replaced P24 with PayU for new online purchases. The active checkout uses server-side OAuth client credentials, exact integer-grosz payloads, a precommitted unique external attempt, bounded timeouts and no automatic order POST retry or redirect following. Only HTTPS PayU redirect hosts in the configured environment can be sent to the browser. OAuth secrets/tokens and the POS second key never enter DTOs or logs; the stored redirect is encrypted.

The separate PayU callback validates MD5 per the provider protocol over raw JSON bytes plus the second key, rejects duplicate/unsupported signature fields, validates order/attempt/amount/currency/POS, then retrieves matching state through authenticated API. Only COMPLETED can atomically confirm and issue. Oversized bodies are rejected, callback routes are rate limited, and browser mutations retain CSRF. Signature rejection causes no payment mutation or provider call. Confirmed payment replay makes no further remote request and cannot regress state. Pending/canceled/capture-waiting states issue nothing. Refunds and merchant capture/cancellation remain outside scope.

Existing P24 records, labels and callbacks/reconciliation are legacy-only; there is no automatic migration or fallback checkout. The current requirement source and AGENTS rules reflect PayU. Sandbox/real SMTP acceptance, approved legal content updates and production enabling remain separate gates; [PayU runbook](../operations/payu.md).
