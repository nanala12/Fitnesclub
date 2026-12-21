# ActiveFit — Frontend Architecture

- **Version:** 1.0 (2026-11-05)
- **Status:** DRAFT FOR REVIEW
- **Source of truth:** `docs/product/requirements.md`, `docs/architecture/overview.md`, `cms.md`, `security.md`, `decisions/ADR-001-activation.md`, HTML references in `design/reference-html/`.
- **Stack:** Laravel + Inertia.js + Vue 3 (Composition API) + TypeScript + Tailwind CSS.

## 1. Purpose and scope

Preserve the supplied ActiveFit HTML designs while replacing static markup, hand-written DOM manipulation and mock data with maintainable Inertia pages and Vue components. One Laravel monolith; no separate REST API for standard browser flows. Backend determines authorization and all business state; client renders server-provided data and uses Inertia form submissions.

**UX copy is always written for the gym member or reception employee, not for developers.** Existing HTML is a visual reference, not a security or data contract.

## 2. Supplied HTML — page mapping

Source ZIP: `activefit-.zip` (12 files). Save extracted originals as unchanged design references, not within the Vite production bundle.

| Reference HTML | Target Inertia page or component | Notes |
| --- | --- | --- |
| `activefit-start.html` | `pages/public/Home.vue` | Hero, tiles, selected plans, news teasers |
| `activefit-cennik.html` | `pages/public/Pricing.vue` | Public plan catalog; max 3 featured on home |
| `activefit-aktualnosci.html` | `pages/public/News/Index.vue` (+ `Show.vue` when content needs detail) | Published CMS posts |
| `activefit-galeria.html` | `pages/public/Gallery.vue` | Single-category image ownership |
| `activefit-kontakt-.html` | `pages/public/Contact.vue` | Club address, hours, map link |
| `activefit-regulamin.html` | `pages/public/Regulations.vue` | Current published version |
| `activefit-zakup-karnetu.html` | `pages/checkout/Create.vue`, `Status.vue` | Guest/account + gift; server-confirmed payment state |
| `activefit-admin-bez-edycji-tresci-strony.html` | `layouts/AdminLayout.vue`, `pages/admin/Dashboard.vue` | Baseline admin shell/navigation |
| `activefit-admin-aktualnosci.html` | `pages/admin/Cms/News/*` | Extract and merge incremental admin features |
| `activefit-admin-cennik-responsywny.html` | `pages/admin/Cms/Pricing/*` | Responsive table / mobile cards |
| `activefit-admin-galeria-uproszczona.html` | `pages/admin/Cms/Gallery/*` | Category names/descriptions; images no captions |
| `activefit-admin-regulamin-wersje.html` | `pages/admin/Cms/Regulations/*` | Single document, version history |

**Important:** the five administrator HTML files represent evolving variants of one dashboard with different features. Merge into one shared admin shell; do not duplicate the complete panel five times.

## 3. Additional screens needed (not in supplied HTML)

| User role | Page | UX obligation |
| --- | --- | --- |
| Guest / customer | `pages/checkout/Status.vue` | Payment pending, paid/waiting for first visit, failed and retry paths |
| Customer | `pages/customer/Dashboard.vue`, `Memberships/Index.vue`, `Orders/Index.vue` | Pending activation, active pass, future renewals, history and PDF access |
| All logged-in roles | `pages/account/Profile.vue`, `Security.vue` | Edit own name, surname, email, phone, password; email reverification |
| Employee | `pages/staff/Memberships/Search.vue`, `Show.vue` | Search by phone, disambiguate holders with shared phone, first-visit activation and entry redemption |
| Employee | `pages/staff/Sales/Create.vue` | Reception cash/card sale, with/without registered account |
| Admin | `pages/admin/Employees/*` | Create/edit/suspend staff, safe invitation via email |
| Admin | `pages/admin/Orders/*`, `Audit/Index.vue` | Orders, channels/methods, critical action history |
| Admin | `pages/admin/Cms/Tiles/*`, `Slides/*`, `Settings/*`, `Schedule/*` | CMS features missing from HTML as dedicated forms |

Build missing views using the same brand elements, spacing and interaction patterns as the references, while ensuring WCAG 2.2 AA basics and mobile readability.

## 4. Suggested folder layout

### Implemented baseline — TASK-004

The starter's existing page names, layouts and route names are preserved. `routes/web.php` maps `/` to `HomeController` → `Welcome.vue`, and authenticated/verified `/dashboard` to `DashboardController` → `Dashboard.vue`. The dashboard is a read-only account overview from the current authenticated user, not a sales dashboard or membership listing. Shared props are defined in `resources/js/types/shared.ts`, page-specific contracts in `types/pages.ts`, and registered through the Inertia module augmentation in `types/global.d.ts`.

- Shared fields: `name`, `businessTimezone`, `sidebarOpen`, and `auth.user` (null for guests, otherwise only `id`, `name`, `email`, `email_verified_at`). The middleware explicitly selects these fields instead of serializing an entire model; timestamps and internal/security attributes are not automatically shared.
- `AuthenticatedPageProps` narrows `auth.user` only inside components rendered behind Laravel's `auth` middleware. The narrower TypeScript type does not authorize access.
- Home page props: `canRegister`, derived from Fortify configuration. Dashboard page props: nullable ISO UTC `accountCreatedAt`; the page formats it in the server-provided business timezone and handles a missing date.
- Controllers remain thin. Add a Form Request, Policy, Action or Job when a real feature requires validation, resource authorization, business logic or asynchronous work; do not add empty layers for this read-only baseline.

### Shared UI — TASK-005

`resources/css/app.css` maps semantic tokens to the reference HTML's warm palette: background `#f3f0ed`, surface `#fffdfb`, text `#393633`, muted text `#706963`, border `#e1dad4`, primary `#5b514b`, and sidebar `#403934`. The existing light/dark preference remains supported, with warm dark tokens and reduced-motion handling. Original HTML stays unchanged, including its initial-space directory name (` design/reference-html/`). Do not copy its fake sales, prices, contacts or remote image dependencies into production pages.

- `PublicLayout` supplies the wordmark, responsive navigation and footer for `Welcome` and `public/*`. The welcome view is an account entry point until TASK-011 supplies real public content.
- `PanelLayout` supplies the shared 246px desktop sidebar, mobile sheet, account identity, logout and skip link. `CustomerLayout` supplies existing account/profile/security links and is the target of the compatibility `AppLayout` wrapper. Settings retain their nested layout.
- `AdminLayout` and `StaffLayout` reuse `PanelLayout` with distinct headings and caller-supplied navigation; `app.ts` selects them for `admin/*` and `staff/*`. They add no routes or authorization. Backend role guards remain TASK-006, and later modules provide actual, authorized navigation. Never infer permissions from a selected layout.
- `AuthLayout` retains the existing authentication forms with the shared wordmark/tokens. Positive tab indices were removed from login/registration; the password-visibility button participates in natural keyboard order. Full authentication copy is part of TASK-006.

Reusable components live in `resources/js/components/shared/` and build on the installed Button/Input/Label/Dialog/Sheet primitives:

| Component | Contract |
| --- | --- |
| `ActionButton` | Native button; defaults to `type="button"`. Set `type="submit"` in forms. `loading` disables repeats, announces `loadingText` and sets `aria-busy`; `disabled` handles unavailable actions. Link buttons continue using the base `Button as-child`. |
| `FormField` | Required `id` and `label`, optional `name` (defaults to `id`), `hint`, `error`, `defaultValue` or `v-model`. Input attributes pass to the actual input; label, hint/error IDs and `aria-invalid`/`aria-describedby` are associated automatically. `InputError` announces errors. |
| `FeedbackMessage` | Required title, optional body slot; info/success/warning/error appearance and status/alert announcements. |
| `EmptyState`, `LoadingState` | Empty-result explanation with optional action slot; loading status with visible text. Caller supplies meaningful copy and real loading state. |
| `ConfirmDialog` | Required trigger slot, title, description and explicit `confirmLabel`; `v-model:open`, `processing`, `error` and optional `destructive`. Emits `confirm` without closing. Caller starts the request, resets processing on failure, and closes after success. Reka traps/restores focus; closing is blocked while processing. Server authorization/idempotency remain mandatory. |
| `Pagination` | Laravel-style `PaginationLink[]` (`url`, `label`, `active`) and optional `loading`. Uses supplied URLs, Polish previous/next labels, disabled boundaries and current-page semantics. Labels render as text; no `v-html`. |
| `ContentImage` | Public image `src` (nullable), required `alt` (empty for decoration), optional dimensions/aspect ratio/loading mode. Reserves layout space, loads lazily by default, and shows accessible missing/error fallbacks. Never use it to expose private PDFs. |
| `BrandLogo`, `NavigationLinks` | Shared wordmark and keyboard-operable, current-page navigation. Layouts only link implemented destinations. |

The profile form demonstrates `FormField` and `ActionButton` with real Inertia validation/submission states. Polish profile validation and save feedback live in `lang/pl/validation.php` and `lang/pl.json`; the existing account-removal UI is localized without changing its backend operation. No new package, database field or business rule is introduced.

Vitest/Playwright are not configured. TASK-005 uses the existing PHP/TS/build checks plus Chrome smoke in a temporary checkout: responsive shells, menu/dialog keyboard trapping and focus return, loading/error/empty/image states, safe pagination labels, real profile save/validation and logout. Component harness routes and synthetic fixtures exist only in that temporary checkout and must not ship with production routes.

The directory tree below is the target organization for later product modules, not a list of empty files to generate in advance.

```text
resources/js/
├── app.ts
├── types/
│   ├── shared.ts
│   ├── membership.ts
│   ├── order.ts
│   └── cms.ts
├── layouts/
│   ├── PublicLayout.vue
│   ├── CustomerLayout.vue
│   ├── StaffLayout.vue
│   └── AdminLayout.vue
├── components/
│   ├── ui/                    # Button, FieldError, Modal, EmptyState, Badge
│   ├── navigation/            # PublicHeader, AdminSidebar
│   ├── memberships/           # MembershipCard, PassStatusBadge, EntryHistory
│   ├── checkout/              # PlanChoice, HolderForm, PaymentStatus
│   └── cms/                   # MediaUpload, RichTextEditor, SortableItems
├── composables/              # Small cross-page UI behavior, not business rules
├── pages/
│   ├── public/
│   ├── checkout/
│   ├── customer/
│   ├── staff/
│   ├── admin/
│   └── account/
└── utils/                    # Pure formatting and display helpers
```

Use PascalCase for Vue components, typed props and emits, Composition API `<script setup lang="ts">`. Resist introducing global state for server-owned membership records. Use Inertia shared props for auth/flash where appropriate, and per-page props for scoped business records.

## 5. Pages, routes and authorization

| Route (illustrative) | Page | Auth/authorization |
| --- | --- | --- |
| `GET /` | `public/Home` | Public |
| `GET /cennik` | `public/Pricing` | Public |
| `GET /karnety/kup/{plan}` | `checkout/Create` | Public or signed-in customer |
| `GET /zamowienie/status/{secure-reference}` | `checkout/Status` | Scoped secure reference / token; no simple order-id lookup |
| `GET /moje-konto` | `customer/Dashboard` | Customer |
| `GET /panel-pracownika/karnety` | `staff/Memberships/Search` | Employee/admin |
| `POST /panel-pracownika/karnety/{membership}/aktywuj` | Action, redirect | Employee/admin + MembershipPolicy + paid status |
| `POST /panel-pracownika/karnety/{membership}/wejscia` | Action, redirect | Employee/admin + policy + active/remaining balance |
| `GET /admin` | `admin/Dashboard` | Admin |
| `GET /admin/aktualnosci` | `admin/Cms/News/Index` | Admin |
| `GET /konto/profil` | `account/Profile` | Authenticated current user |

These are proposed readable routes, not a promise of a public API. Controllers are thin, authorize on backend, produce typed page props, and redirect with flash messages after writes.

## 6. Membership state — source of truth is Laravel

| State | Customer-facing text | Staff action | Dates displayed |
| --- | --- | --- | --- |
| `awaiting_payment` | „Oczekujemy na potwierdzenie płatności.” | No activation | None |
| `payment_failed` | „Nie udało się dokończyć płatności. Spróbuj ponownie.” | No activation | None |
| `pending_activation` | „Karnet opłacony. Aktywujemy go podczas pierwszej wizyty w klubie.” | **Aktywuj karnet** | „Początek ważności: przy pierwszej wizycie” |
| `scheduled` | „Karnet opłacony. Nowy okres rozpocznie się [data].” | No reactivation | Actual known dates |
| `active` | „Karnet aktywny — ważny do [data].” | Redeem if eligible | Actual known dates |
| `expired` | „Okres ważności karnetu zakończył się.” | History only | Historical dates |
| `exhausted` | „Wszystkie wejścia zostały wykorzystane.” | Disable entry button | Entry balance and history |

**Rules:** purchase confirmation never tells the user that validity has started. The first-visit button is available only to staff/admin and only for paid, not-yet-activated passes. Clicking activation does not automatically record a limited-entry visit. When a guest receives the immediately emailed PDF before first visit, it must not contain invented validity dates. Failure of email does not affect paid status.

### Minimal TypeScript boundary (illustrative)

```ts
export type MembershipView = {
    id: number;
    planName: string;
    holderName: string;
    status: 'pending_activation' | 'scheduled' | 'active' | 'expired' | 'exhausted';
    startsOn: string | null;
    expiresOn: string | null;
    entriesRemaining: number | null;
    canActivate: boolean;
    canRedeemEntry: boolean;
};
```

`canActivate` and `canRedeemEntry` are **derived, permission-scoped hints** from the backend; server policies and atomic validation remain authoritative. Do not use phone/email as automatic identity merge keys.

## 7. Inertia forms and errors

- Prefer `useForm()` (or typed standard Inertia visit) for non-trivial edits. Server Form Requests validate and return field errors; client-side checks only improve UX.
- Disable primary submit while processing; show inline errors, global error/flash feedback, and accessible focus after validation. Avoid duplicate `POST`s on double-click; business layer must also be idempotent.
- Purchaser and holder have separately labeled fields. Default „Dla siebie”; selecting „Dla innej osoby” reveals holder details and delivery email.
- Purchases remain **one pass per order**. Unregistered customers provide name, surname, phone and email. Regulation checkbox must link to the published version; record accepted version and timestamp server-side.
- Payment result page may show `processing` until verified P24 status; returning from the gateway does not mean success.
- First-visit activation UI should use an explicit confirmation dialog, show plan/holder and the resulting validity range before committing where possible. If server returns 409 after concurrent activation, refresh data and show actual saved dates.
- Use status/empty-state messages rather than raw backend exception text.

## 8. CMS component design

- **Public site:** show only published/visible records; no CMS edit controls on public pages.
- **News:** sanitized HTML, safe rich text, status and publication scheduling if approved; image belongs only to that content item.
- **Gallery:** category `name` + `short_description`; images have no editorial titles/descriptions. One image owned by one placement; removing it deletes the media record and physical file after commit (with failure recovery).
- **Plans/pricing:** one `membership_plans` source for both checkout and CMS; show up to **3 featured** plans on homepage; changing prices never mutates sold snapshots.
- **Regulations:** one published content entry with immutable version history; display current version and require online checkout acceptance of its version.
- **Tiles/slides:** explicit forms, title/description/image/order/visibility where approved. Carousel images and caption text are accessible.
- **Opening hours:** at most one interval per weekday; no holiday exceptions in MVP.
- **Rich text:** use a constrained WYSIWYG; sanitize on server and render only already-cleaned HTML; never trust editor output by default.
- **Uploads:** show local preview, progress/error, confirmation for delete, and never expose protected PDF files in public media.

## 9. Responsive UX, accessibility, SEO

- Build mobile-first. For dense staff/admin tables, switch to stacked cards or a consciously designed horizontal scroller. Never hide critical buttons off-screen.
- Touch targets around 44×44 px. Visible focus, semantic form labels, keyboard-operable carousel/dialogs, accessible validation, status text in addition to color.
- Screen readers receive state changes via `aria-live` where appropriate; dialogs trap focus and restore it on close.
- Public pages get meaningful `<title>`, metadata, canonical URL policy, semantic headings, optimized images and accessible alternatives. Configure Inertia SSR for SEO where needed, and test generated HTML.
- Do not ship reference HTML inline JS or remote stock-photo hotlinks as production dependencies. Replace with approved CMS assets.

## 10. Testing and review gates

**Pest / Laravel Feature:** server returns scoped props and denies employee access to staff-management, denies customer activation, protects guest status links; CMS publish permissions; max 3 featured plans; regulation version acceptance.

**Frontend unit/component (recommended Vitest + Vue Test Utils):** present pending activation without dates; when scheduled show dates; shared-phone holder selection; checkout guest/gift switching; responsive form validation; loading/error states.

**Browser E2E (recommended Playwright):** public browsing → checkout → paid pending screen; staff search → select holder → activate once → active dates; customer account history; CMS editing/news/regulation; accessibility keyboard flows. Use test doubles for P24/email and never real charges.

**Mandatory cases:** payment verified but no first visit; PDF before activation; no second PDF or new pass on email retry; concurrent activation; no entry deduction on activation; concurrent last entry; leap-year/month-end calculation; suspended employee forbidden; invalid image upload and rich-text XSS filtering.

## 11. Implementation order

1. Starter: Laravel + Inertia + Vue 3 + TS, shared design tokens, route naming and layouts.
2. Public pages read-only from static fixtures; align visual regression against HTML.
3. Auth/profile and staff/admin access guards.
4. Staff holder search, membership status cards and pending activation first-visit form.
5. Checkout guest/account, payments integration and PDF dispatch using backend contracts.
6. Customer dashboard, orders, pass history, responsive staff panel.
7. CMS editor modules (news, gallery, regulations, tiles/slides, plan pricing, contact/schedule).
8. Validation, E2E, security review and accessibility checks before production.

**Implemented account settings — TASK-008 (2026-11-13):** the own-profile page uses typed dedicated Inertia props and a controlled `useForm` for separate first/last name, email and international phone. Successful saves refresh defaults from the server, including normalized phone. Legacy names are shown as a hint without guessing their split. Shared field components associate labels, hints and validation errors; submitting and success states are explicit. Email changes show verification guidance and a loading-aware resend action. The password form provides Polish copy, current-password validation, confirmation, accessible errors and save feedback. Customer/employee/admin use the same own-account settings routes and backend policy. Existing shells and color tokens are preserved. Chrome smoke checked actual saves, duplicate-email validation, password failure/success, re-verification, all three roles, separate-name registration and responsive profile widths (320/768/1280px), with no JS exceptions.

**Implemented employee management — TASK-009 (2026-11-13):** the admin shell links to a paginated team list and shared create/edit form. Both use real server props and existing tokens/components. The form exposes first/last name, contact and the two team roles; backend authorization remains authoritative. Invitation status means awaiting password setup, not confirmed delivery. Separate loading-aware actions cover resend and confirmed suspension/resumption. Staff/admin use own profile routes for self-service; own access controls and destructive account removal are unavailable. Mobile labels, wrapping actions, associated errors and confirmation focus behavior reuse the shared primitives. Chrome smoke exercised queue-delivered setup, login, permission denial and live-session suspension on isolated fixtures. List/create/edit layouts were checked at 320/768/1280px; no overflow or JS exceptions.

**Implemented audit viewer — TASK-010 (2026-11-13):** the administrator navigation includes History of changes at `/admin/audyt`. A responsive list displays real operations with actor/current name and historical role, subject reference, Warsaw timestamp, safe before/after values and changed-field labels. Empty state and shared pagination use actual server props; there are no mutation/export controls or fabricated entries. Raw stored JSON and unknown event/subject strings are never rendered; actor text uses Vue escaping. Chrome smoke verified empty state, an actual staff suspension visible in history, system attribution, Warsaw DST conversion and pagination, plus customer denial. At 320/768/1280px there was no horizontal overflow or JS exception; a mobile screenshot was inspected.

**Account activation design — 2026-11-16:** `auth/ActivateAccount` and a dedicated account activation layout implement the supplied ` design/reference-html/activefit-ustawienie-hasla-podglad.html` (original preserved). Brand header, centered card, account email, text show/hide controls, primary action, contact link and footer follow the reference using existing tokens/components; dark theme remains supported. Fortify selects this page only for a valid broker token belonging to a non-suspended pending employee/admin invitation. Ordinary reset and invalid/expired/unrelated links retain the generic reset view; malformed query email is normalized safely and the existing authentication timebox is applied to context lookup. The view posts to the existing reset endpoint; opening it does not accept the invitation. Real server validation, pending state, one-time token use and subsequent login are preserved. Password hints and HTML constraints follow server-provided `passwordRules` instead of copying demo-only limits: local/test default is 8, production default is 12 with the existing complexity rules. Public contact data in this dedicated footer comes from the supplied reference; use the CMS contact source when it is implemented. `PasswordInput` adds an optional text toggle without changing default icon behavior on other pages. Chrome verified reference/app desktop and mobile screenshots, 320/768/1280px without overflow, show/hide state, server confirmation error without activation, valid password setup/email verification and staff login, with no JS exceptions. Eleven new Pest view/context tests and the existing invitation tests passed; full `composer ci:check` passed including 313 MySQL tests / 1420 assertions. No account password policy, guest ownership, membership activation or prior reverted navigation/logout changes were introduced.

**Profile consolidation — 2026-11-16:** the generic staff dashboard contained only a read-only account summary and duplicated the useful self-profile flow. At the user's request, its navigation entry is removed from admin/staff menus and the unused `staff/Dashboard.vue` is deleted. Employee `/dashboard` now redirects directly to `profile.edit`; the existing guarded `/panel-pracownika` URL remains as a redirect to the same profile, preserving bookmarks and role/verification boundaries. Admin dashboard and real employee-management/audit functions remain available. Actual staff operational modules will supply their own views when implemented. Updated routing/authorization/invitation tests passed; full `composer ci:check` passed including 313 MySQL tests / 1425 assertions.

**Employee list access actions — 2026-11-16:** each manageable team row now shows a confirmed “Zawieś” action beside “Edytuj”, or “Przywróć dostęp” for a suspended account. The shared confirmation/form behavior keeps loading/error states and identifies the target by name. Own-account rows expose no suspension control. The existing guarded access endpoint accepts a validated list context and positive page number, redirecting to that list page after mutation; edit-form requests keep their original edit destination. Arbitrary return URLs are rejected. Existing authorization, session revocation and atomic audit logic are reused. Four new regression cases cover list destinations, edit compatibility and invalid context. Full `composer ci:check` passed including 317 MySQL tests / 1445 assertions; Chrome verified cancel, suspend/resume, staying on the list, self-control exclusion and two persisted audit events, with no overflow at 320/768/1280px or JS errors.

**Public website — TASK-011 (2026-11-16):** public navigation now links Start/Oferta/Cennik/Grafik/Aktualności/Galeria/Regulamin/Kontakt. Eight responsive views reuse warm tokens, shared public layout, typography and supplied HTML composition. Empty production content shows honest empty states; sample photos/prices/contact/hours/legal text are not seeded. Manual carousel has buttons, keyboard arrows and a live position; no autoplay/focus surprises. Gallery categories, paginated thumbnails and Reka lightbox support keyboard/Escape/focus behavior without per-image editorial descriptions. Published news has a dedicated detail route and paginated list. All stored descriptions/body text render escaped; rich-text integration awaits the approved sanitizer in CMS modules. Contact/hours/footer come from nullable singleton settings, also reused in activation UI after the owner rejected the old demo contacts. PublicSeo uses server metadata, with equivalent escaped tags in initial Blade HTML and matching `data-inertia` keys to avoid duplicate metadata after navigation. Pricing remains empty pending the single membership-plan source in TASK-019/020; no fake purchase control is shown. Chrome checked empty/populated states across all pages at 320/768/1280px, navigation/dialog/carousel keyboard behavior, image loading, publication denial, pagination, safe text and SEO metadata; no JS exceptions. Screenshots inspected; synthetic bitmap/content remained only in the test environment.

## 12. Decisions still open

- Unsupported different-plan renewals, purchases of multiple passes for one holder and carryover after expired entry passes.
- Policy for how long paid but unactivated passes may remain pending.
- Refund/cancellation/retention rules, purchases for minors and recipient email verification for gifts.
- Exact SSR hosting/setup and selected editor/upload library are implementation choices to confirm with infrastructure.

These do not permit the agent to silently invent business rules. **ADR-001 is accepted, not open.**


### Administrator navigation organization — 2026-11-30

At the owner's request, the administrator sidebar now has a separate Pulpit link and four collapsible groups: Sprzedaż (sales history, reception, membership plans, price categories/services), Strona klubu (offering tiles, carousel, news, gallery, schedule, regulations, contact), Administracja (employees, audit, PDF deliveries) and Moje konto (profile, own passes/orders). All 18 existing destinations are retained. Labels and icons distinguish catalog maintenance from sold memberships.

Typed NavGroup data is optional in PanelLayout, so employee/customer flat menus keep their existing structure. Native details/summary provides keyboard interaction. The current destination's group opens automatically and matches child edit/create paths at a path boundary, with aria-current on its parent destination. Sprzedaż opens by default on the dashboard. Desktop uses a scrollable navigation area and a separate account/logout footer; the mobile sheet renders the same groups, keeps its footer accessible and closes after selecting a link. Existing theme colors and server authorization are unchanged.

Verified frontend formatting/lint, TypeScript and production build. Extended the guarded Chrome scenario to check all 18 links, default disclosure state, keyboard Space activation, active create-page parent, mobile selection/closing and no horizontal overflow; the full existing checkout/reception/CMS/profile scenario passed. Desktop/mobile screenshots inspected. Test data stayed in disposable fixtures. Requirement scope: NFR-005 and the existing ADM/CMS navigation functions.

### Administrator dashboard visual refresh — 2026-11-30

The dashboard uses larger metric cards, a highlighted revenue summary, a separate date-filter panel and a compact recent-order list. Existing warm theme tokens are reused throughout; no theme colors, business calculations, routes or permissions change. All five metrics, server-formatted amounts, date filtering, order states, detail links and empty state remain available. The recent-order list remains independent of the selected payment period. Mobile layout stacks sections and actions without shrinking their text columns. Scope: ADM-001 and NFR-005.

Validation covers the existing 14 dashboard feature tests (127 assertions), frontend formatting/lint, TypeScript and production build. The guarded browser scenario checks populated metrics, date filtering, independent recent orders and horizontal overflow at 320, 390 and 1440 px; desktop/mobile screenshots are captured for visual inspection.

### Public homepage layout refinement — 2026-11-30

The homepage keeps its existing colors, CMS content and destinations. The fixed-height hero (540 px desktop / 560 px mobile) separates its scrollable text from a persistent offer link and manual slide controls, preventing long descriptions from clipping the action. The text area remains keyboard accessible, resets scroll position after slide changes and uses a thin scrollbar derived from the existing theme token. Offer cards use two desktop columns for up to two items and three for larger lists, retaining the three-line excerpt and existing detail links. Spacing, card corners and headings are aligned with the refreshed panel styling. Shared offer-card styling also applies to the offer index. Scope: WEB-001, WEB-003, WEB-004 and WEB-006.

The guarded Chrome scenario now seeds long/short slides and two offers in disposable SQLite with media isolated under /tmp. It verifies constant slide height, complete action visibility, no horizontal overflow at 320/390/768/1440 px, manual and keyboard navigation, and the offer destination; screenshots support visual inspection. Existing checkout/reception/CMS/profile regression remains included. Frontend formatting/lint, TypeScript, production build and Pint checks cover the changed code.

At the owner's further request, the homepage hero now spans the full available viewport width directly below the header, with square outer corners. Its inner text/actions remain centered at the existing 1170 px content limit. PublicLayout removes the constrained main container only for Welcome; the remaining homepage sections provide their own existing-width container, while other public pages retain their original layout. The browser scenario also checks both hero edges and alignment beneath the header at all four widths. Colors, fixed slide heights and carousel behavior remain unchanged.

The homepage membership section likewise uses a full-width band in the existing secondary background color, with its heading, cards and price-list link inside the centered 1170 px container. Other sections retain their content width and spacing. The same browser widths verify both edges of this background band without changing catalog or purchase behavior.

The contact call-to-action uses the same full-width background pattern in the existing card color, with horizontal borders and a centered inner container. Its copy and contact destination are unchanged. The browser width assertions cover this band as well.

### Account pages retain the role's panel — 2026-12-01

The shared AppLayout selects AdminLayout, StaffLayout or CustomerLayout from the authenticated user's server-provided role. Profile, security, appearance, own memberships and own orders therefore retain the operational navigation for administrators and employees. SettingsLayout remains the inner account-settings navigation. The shared user payload adds only the role enum; authorization remains enforced on the server. Scope: ACC-011/012 and existing administrator/employee access rules. Regression coverage checks the server-provided role for all three roles across five personal routes, and Chrome checks administrator profile navigation from the actual sidebar, personal routes, the mobile menu and employee/customer profile menus.

All private pages, including admin/* and shared staff/* reception pages, now resolve through this same AppLayout. The page namespace no longer forces an administrator into the employee shell when handling memberships. Public/authentication layouts retain their dedicated presentation. Chrome visits every one of the 18 administrator menu destinations and compares the complete ordered menu, in addition to the account/mobile/employee/customer checks.

### Contact information labels — 2026-12-01

The public contact page and shared footer explicitly label address, telephone and email with semantic definition lists and decorative icons. The compact activation footer uses the same labels. Administrator employee lists and purchaser/holder sections in sales details likewise label existing phone/email values. Already-labelled profile, staff-holder and contact-edit fields remain consistent. Colors, source data, masking, links and authorization are unchanged; no additional personal fields are exposed. Scope: WEB-002/006, CMS-005 and existing administrator sales/employee views.

### Regulation editor/display consistency — 2026-12-01

Public regulations and the administrator's read-only regulation view now use the same normal HTML whitespace handling as the rich-text editor. Removing their whitespace-pre-line overrides prevents formatting newlines inside ordered lists from becoming blank lines or placing text below its marker. Explicit br elements, paragraphs and shared rich-text typography remain intact; stored HTML, sanitization and publication/version rules are unchanged. The editor accepts an optional label so the regulation form says Treść regulaminu. The existing Chrome publication regression includes multiline HTML and compares the first list-text offset in the editor and public page, while retaining sanitizer and explicit-line-break checks. Scope: CMS-001/011 and WEB-002.

### National phone entry — 2026-12-01

Every telephone FormField displays saved Polish +48/0048 numbers as the national nine digits, while retaining the existing backing model. New input accepts e.g. 555 334 333 without asking for a country code. Shared phoneNumberForInput changes only telephone fields; numeric mobile keyboards apply to them, while other input modes remain intact. Registration/profile/staff fields use tel-national autocomplete. All phone labels, examples and validation hints use the national format, including CMS contact and reception/admin searches. PhoneNumber::normalize adds +48 to a valid nine-digit national input before existing validators, account uniqueness checks, order fingerprinting and searches. Existing international records and historical snapshots are preserved. Tests cover new/duplicate registrations, profile updates for each role, employee creation, purchaser/holder snapshots, reception, shared-phone lookup and CMS contact; Chrome exercises national entry and saved-profile display. Scope: ACC-007–012, ORD, STAFF and CMS-005.

Validation for national phone entry: 337 SQLite tests / 2262 assertions passed (five MySQL-specific locking cases skipped there); all 55 checkout tests / 269 assertions then passed on isolated MySQL, including those five cases. Frontend formatting/lint, TypeScript, build and the complete Chrome regression passed. The browser also verifies national-only phone FormData in registration and country-code-free prefilled profile fields.

### Homepage offering preview — 2026-12-01

HomeController requests six published offers using an optional query limit in PublicSiteContent::offers. CMS sort order and eager-loaded media remain unchanged; the public offer index uses the unbounded default. The homepage adds a right-aligned Przejdź do oferty link below the preview when offers exist. Server regression checks six of eight published items while excluding a higher-priority hidden item; Chrome fixtures include eight offers and exercise the new link from the six-card preview to the full eight-card index. Scope: WEB-001/003 and CMS-006.

### Full-width homepage news strip — 2026-12-01

The owner clarified that the original vertical cards should remain side by side, with additional articles extending across the screen. NewsCards restores image-above-copy cards and a responsive three-column grid on the news index. Its optional fullWidth variant places the homepage's six latest published posts in a horizontally scrollable, keyboard-focusable strip spanning the viewport, with cards up to 360 px wide (85vw on narrow screens). The heading retains its centered content container. Existing colors, dates, excerpts, detail links and index pagination are preserved. Browser coverage checks the strip edges, card arrangement, access to the last article and absence of page overflow at 320/390/768/1440/1920 px. Scope: WEB-002/006 and CMS-003.

### Timed entry packages — 2026-12-01

The owner replaced unlimited new 4/8-entry packages with 1/2-month validity, starting at first visit. Admin catalog editing derives these fixed periods from entry count; other entry counts retain unlimited validity. Public plan cards, pricing rows, checkout, reception and PDF show the purchased period. Staff/customer/admin remaining-entry displays no longer claim all packages are unlimited. Checkout and reception explain that a subsequent purchase creates an independent pass without carrying entries. Existing order snapshots remain authoritative, including legacy unlimited passes and already-bound legacy renewals. Operational details: docs/operations/entry-pass-validity.md.

### Price-category visibility and deletion feedback — 2026-12-01

Public pricing filters now include only categories with actual public price rows. A category containing solely hidden services or inactive/hidden plans therefore cannot lead to a misleading empty filter. The administrator overview counts all assigned plans/services and the currently public items using aggregate queries; it explains hidden assignments, links to the management lists and disables deletion for nonempty categories. Server-side deletion checks and catalog locks remain authoritative, including stale pages and direct requests. Nothing is published, reassigned or deleted automatically. Regression fixtures reproduce the Zabiegi category with hidden assignments. Scope: WEB-007, CMS pricing and existing plan-history protection.

### Collapsible gallery categories and smaller thumbnails — 2026-12-07

The owner clarified that the four-category preview and six smaller images apply to the gallery. The previous pricing/news presentation changes were reverted. Gallery starts with four category links plus All photos; an accessible expand/collapse control reveals the remaining categories. A selected later category remains available when the list is collapsed. Thumbnails use two columns on narrow screens, three/four at intermediate widths and six on desktop, retaining the existing full-image dialog, category filtering and pagination. Scope: WEB-002/006 and CMS gallery publication rules.

### Staff-selected activation date — 2026-12-07

The shared staff/admin membership activation dialog includes an editable date field, defaulted by the server to today's Warsaw date. Its scoped payload is accepted only for activation. ActivateMembership validates the date, calculates the purchased period from it and retains the actual UTC operation timestamp and actor. Earlier/future starts are supported; existing scheduled-state and redemption checks gate future starts. Repeat activation preserves the first committed dates. ConfirmDialog exposes a default content slot for the field, retaining its processing and focus controls. Generic scheduled-state copy now covers both renewals and new passes activated with a future start.

Validation for selectable activation dates: 731 sales tests passed with 37 MySQL-specific cases skipped in the SQLite run (5408 assertions). The targeted MySQL activation suite passed 43 tests, including competing custom dates. Chrome verified changing the date in the confirmation dialog, cancellation and the complete checkout/staff regression. Pint, frontend checks, TypeScript, build and PHPStan on the changed backend files passed. No existing membership dates or purchase records were migrated.

### Current PDF after activation — 2026-12-07

Authorized PDF downloads for passes with an established start render the current purchased terms and actual validity dates, including a staff-selected future period. GenerateMembershipPdf shares the locked payment/membership/delivery validation between initial cached delivery generation and current rendering. Current bytes stream privately with no-store headers and do not overwrite the historical delivery file, create another delivery, send mail or change purchase history. Pending downloads retain their original cache behavior. Existing non-expiring snapshots show only the start date; no expiry is invented.

Validation: the PDF/delivery suite passed on SQLite and MySQL. Chrome downloaded the same pass before and after custom-date activation and verified the documents differ; text extraction from the actual downloaded file confirmed the real start/end dates and absence of the pending-activation message. Tests also cover guest session access, unchanged historical artifacts/purchase state, renderer failure and payment/recipient validation. Pint, frontend test formatting and PHPStan on the changed backend files passed.

### Current and completed own memberships — 2026-12-07

The personal membership index defaults to Current and offers a Completed tab with per-account counts. CustomerMembershipController applies the owned purchaser/holder scope before counting or filtering; expiry before today's Warsaw date and exhausted entries move a started pass to Completed. Explicit non-null checks make the negated current query safe for pending and non-expiring passes. Filtering precedes pagination and its query persists across pages. Tab changes reset pagination; completed details link back to the completed list. Both lists retain private headers, PDF access and holder distinctions. The index no longer describes every entry pass as unlimited, since new 4/8-entry packages have an expiry.

### Immediate reception membership list — 2026-12-07

Staff/admin membership handling now lists the latest purchases immediately, paginated in groups of 15, with the existing server-side role/suspension checks. Phone search still narrows results through session state and clearing it restores the full first page; phone numbers do not enter URLs. Registered-account suggestions remain available only after a phone search. List cards include existing validity dates and remaining entries, while payment/activation/redemption stay on the selected detail page. No extra contact fields or public directory are exposed.

### Administrator customer directory — 2026-12-07

AdminLayout adds Klienci klubu under Sales, retaining the shared role-aware shell on list and profile pages. CustomerController gates every read/search by the current administrator role and suspension state, with verified/authenticated route middleware, throttling, encrypted history and private no-store headers. Accounts are restricted to customer-role users and include contact data, verification/suspension flags and aggregate counts without credentials. Profiles query only explicit purchaser/holder IDs. The separate guest-order tab includes any order with an unregistered purchaser or holder; duplicated contacts remain distinct and never claim an account's history. Search is validated, stored in the session, supports normalized national phones and escapes SQL LIKE wildcards. Lists are paginated and reuse existing order detail/reception routes. Read-only navigation creates no accounts, payments, invitations or emails.

Validation for the customer directory: 25 PHP directory/account-panel tests passed, plus all 10 directory tests on isolated MySQL. Chrome verified searching an account, its linked purchase history, the separate guest-order tab, narrow layouts and preservation of all 19 administrator menu destinations. Frontend formatting, TypeScript, build, Pint and PHPStan on the new controller passed.

**Kontakt — mapa i wirtualny spacer, 2026-12-17 (WEB-002/006, CMS-005):** Publiczny kontakt zawiera responsywną mapę Google i przycisk panoramy Google Street View przeniesione ze starej strony `https://www.activefit.pl/kontakt`. Mapa ładuje się leniwie, ma opisowy tytuł i obsługę pełnego ekranu; zewnętrzne odnośniki otwierają nową kartę z `noopener noreferrer`. Adresy osadzenia i panoramy są stałymi tej lokalizacji w `public/Contact.vue`; istniejący odnośnik mapy z CMS pozostaje niezależny. Nie wymagamy klucza API, migracji ani ponownego seedowania. Chrome: 320/390/768/1440 px, brak poziomego przewijania i wyjątków JavaScript; mapa rzeczywiście wczytuje się z Google. Sprawdzono kompilację i typy frontendu oraz istniejące testy publicznych stron i kontaktu.

**Stopka — dofinansowanie i karty, 2026-12-17 (WEB-002/006):** Wspólna stopka pokazuje oryginalną planszę dofinansowania PROW 2014–2020 po lewej, dane klubu pośrodku i grafiki Benefit Systems, Medicover Sport, FitProfit oraz PZU Sport po prawej. Znak PZU pochodzi z oficjalnej strony sport.pzu.pl i ma widoczny podpis „PZU Sport”. Zamiast dodatkowego dolnego pasa używamy jednego układu na szerokim ekranie; cztery karty są w siatce 2 × 2 na każdej szerokości ekranu, z poszerzoną prawą kolumną na komputerze. Pełny tekst planszy pozostaje dostępny dla czytników ekranu. Pliki są w `public/images/partners/` i nie wymagają seederów ani pobierania grafik ze starej domeny przez odwiedzających. Aktualizacja 2026-12-21: oznaczenia dofinansowania i kart są widoczne wyłącznie w pełnej stopce publicznych stron klubu. Kompaktowa stopka logowania, rejestracji, aktywacji konta oraz paneli administratora, pracownika i klienta nie pokazuje tych sekcji i nie rezerwuje dla nich kolumn. Chrome potwierdził obecność stopki na wszystkich publicznych podstronach, ekranach logowania/rejestracji i panelach trzech ról, rzeczywiste wczytanie pięciu grafik, brak poziomego przewijania przy 320/390/768/1024/1440 px oraz wysokość poniżej 350 px na ekranie 1440 px. Pełna regresja przeglądarkowa, typy i kompilacja przeszły; `public/build` przebudowano dla działającej aplikacji.

**Menu personelu i aktywacja — 2026-12-21 (STAFF, ACT-01):** Menu administratora i pracownika nie zawiera pozycji „Moje karnety” ani „Moje zamówienia”; menu klienta pozostaje bez zmian. Lista „Obsługa karnetów” pokazuje bezpośredni przycisk „Aktywuj karnet” dla opłaconych, jeszcze nieaktywowanych karnetów, według wspólnej reguły `OrderSummary::canActivate`. Przycisk otwiera istniejący wybór daty i potwierdzenie; samo wejście w link nie aktywuje karnetu ani nie odlicza wejścia. Uprawnienia i walidacja operacji pozostają po stronie serwera.

**Kolejność kroniki — 2026-12-21 (WEB-002, CMS-003):** `PublicSiteContent::orderedPublishedNews` zachowuje kolejność 53 źródłowych wpisów ze wszystkich sześciu stron starej kroniki. `config/club-chronicle.php` zawiera ich stabilne slugi wyliczone z oryginalnych URL-i; sortowanie SQL działa przed paginacją i ograniczeniem podglądu strony głównej. Daty importu i identyfikatory nie wyznaczają kolejności archiwum. Nowe wpisy poprzedzają archiwum, od najnowszej daty publikacji. Nie publikujemy szkiców i nie zmieniamy treści ani dat w bazie. Wdrożenie wymaga kodu PHP i pliku konfiguracji oraz ponownego `php artisan config:cache`, jeżeli konfiguracja na hostingu jest buforowana; bez migracji i ponownego seedowania.

**Stopka poza stroną publiczną — 2026-12-21 (WEB-006):** Zgodnie z kolejną prośbą właścicielki usunięto pozostałą stopkę z logo ActiveFit z paneli administratora, pracownika i klienta oraz ekranów logowania, rejestracji, resetowania hasła i aktywacji konta. Te układy nie renderują już `ClubFooter`, więc nie pozostaje pusty brązowy pas. Publiczna stopka klubu oraz logo w nagłówkach i panelu bocznym pozostają bez zmian.

**Menu profilu — 2026-12-21 (ACC):** Na prośbę właścicielki usunięto zakładkę „Bezpieczeństwo” z menu klienta i pomocniczej nawigacji ustawień konta. To zmiana nawigacji; istniejący formularz i serwerowa obsługa zmiany hasła pozostają dostępne pod dotychczasowym adresem.
