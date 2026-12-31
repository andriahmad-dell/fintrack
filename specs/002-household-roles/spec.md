# Feature Specification: FinTrack 002 - Household Roles, Delegated Budgets, Bilingual Guided Interface, and Release Readiness

**Feature Branch**: `002-household-roles`

**Created**: 2026-12-31

**Status**: Draft

**Input**: User description: Extend FinTrack 001 with one-household manager/member roles, delegated budgets, release-ready authentication, a bilingual accessible guided interface, and production readiness.

## Clarifications

### Session 2026-12-31

- Q: Should child members sign in with an email address and password, a username and PIN, or a username and password? → A: Child members use a unique household username and password; an email address is not required.
- Q: Should a manager be able to set a delegation as a fixed monthly allowance that automatically renews each month? → A: Yes; the manager may opt in to automatic monthly renewal and pause or revoke future periods.
- Q: May a member keep a personal financial ledger in FinTrack that the household manager cannot see? → A: No; a manager-hidden personal ledger is out of scope for Feature 002.
- Q: Should Feature 002 include handing the household manager role to another member? → A: No; manager handoff remains out of scope for Feature 002.
- Q: Which accessibility standard and conformance level should Feature 002 target? → A: WCAG 2.2 AA.
- Q: What happens when spending exceeds a delegation's limit? → A: Allow the spending, warn the member, and flag the delegation as overspent.
- Q: May a member move planned amounts between categories inside a delegation? → A: Yes, within the delegation's total limit and among categories already included in the delegation.
- Q: Should the default language follow the browser's language and fall back to Bahasa Indonesia? → A: Yes.
- Q: Should the manager get in-app alerts when a member's delegation is near or over its limit? → A: Only when over the limit. Reuse the existing overspend flag. The manager sees the flagged delegation on the dashboard, in the delegation list, and in its detail view, with the amount over and when it went over. The flag clears only if spending returns within the limit, and the clearing is recorded in the activity log. There are no near-limit or percentage alerts and no email, SMS, or push notifications.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Sign In and Bootstrap a Household (Priority: P1)

On a new installation, an operator uses a supported setup step to establish the
single household and its manager. Managers and members can securely sign in and
sign out. Protected pages return a signed-out visitor to sign-in and back to
the requested safe internal page. Repeated failed attempts are throttled or
locked out without revealing whether an account exists.

**Why this priority**: Household identity and safe access are prerequisites
for every role, delegation, and financial workflow in this release.

**Independent Test**: On a disposable installation, establish the first
household and manager, reject a second setup attempt, exercise sign-in,
sign-out, safe return paths, and the configured failed-attempt policy.

**Acceptance Scenarios**:

1. **Given** an installation with no household, **When** an authorized
   operator completes the supported setup step, **Then** exactly one household
   and its manager are established and the setup step cannot be reached through
   the public interface.
2. **Given** a household already exists, **When** the setup step is attempted
   again, **Then** it refuses without changing the household or its accounts.
3. **Given** a signed-in user on any page, **When** they choose Sign out,
   **Then** the server ends the session and the next protected request requires
   sign-in.
4. **Given** a signed-out visitor requests a protected internal page, **When**
   they sign in successfully, **Then** they return to that page; an external or
   otherwise unsafe return target is ignored.
5. **Given** repeated failed sign-in attempts for an account and their source,
   **When** the configured threshold is reached, **Then** further attempts are
   throttled or blocked and the response does not reveal whether the account
   exists.
6. **Given** a member's role or delegation changes, **When** the change is
   committed, **Then** the member's session is rotated; if access is removed,
   the member is signed out on their next request.

---

### User Story 2 - Manage Household Members (Priority: P1)

The manager creates a member account with a display name and unique household
username, and establishes an initial password or sends an invitation. The
manager can deactivate, reactivate, and reset a member's password. Deactivation
prevents sign-in but preserves the member's activity and financial history.

**Why this priority**: Delegated participation requires manager-controlled
accounts while keeping the household's ownership and authority unambiguous.

**Independent Test**: With one household and manager, create or invite two
members, verify their access, deactivate and reactivate one, and confirm that
history is retained and no second manager can be created.

**Acceptance Scenarios**:

1. **Given** the household manager is signed in, **When** the manager creates
   a member or sends an invitation, **Then** the member can establish or use
   the provided sign-in credentials and public sign-up remains unavailable.
2. **Given** a member has financial history, **When** the manager deactivates
   that member, **Then** the member cannot sign in and the history remains
   available to the manager.
3. **Given** a deactivated member, **When** the manager reactivates the
   account or resets its password, **Then** the account follows the updated
   status or credentials without changing its history.
4. **Given** a household already has its manager, **When** any user attempts
   to create or promote a second manager, **Then** the action is refused.
5. **Given** existing Feature 001 records owned by user ID 1 on staging,
   **When** the household model is established, **Then** those records become
   the household's data under the operator's account (user ID 1) as manager,
   with no unexplained or silent ownership changes.

---

### User Story 3 - Delegate and Review Budgets (Priority: P1)

The manager delegates a period budget to a member, sets its amount, and limits
it to selected cost categories and/or recurring bills. The member records
spending and bill payments inside that scope and sees remaining funds, progress,
and the agreed overspend behavior. The manager may opt for a fixed monthly
allowance to renew automatically. The manager sees every delegated line item,
its actor and time, and household reports that include delegated spending once.

**Why this priority**: Delegation is the core new household workflow and must
preserve financial privacy, accountability, and correct reporting.

**Independent Test**: Create separate delegations for two members; verify
in-scope entries, reject out-of-scope reads and writes, revoke one delegation,
and reconcile manager reports to the underlying spending without duplicates.

**Acceptance Scenarios**:

1. **Given** a manager and active member, **When** the manager assigns a
   period, limit, and selected categories or recurring bills, **Then** the
   member receives access only to that delegation and its related entries.
2. **Given** an active delegation, **When** the member records an in-scope
   expense or bill payment, **Then** the entry is included in that delegation's
   progress and remains visible in manager detail.
3. **Given** a member attempts to access another budget or a record outside
   their delegation by direct link or identifier, **When** the request is
   processed, **Then** access is denied without exposing the record's contents.
4. **Given** a member is filling in a delegation form, **When** the manager
   revokes that delegation before submission, **Then** the submission is
   rejected, no unauthorized change is saved, and prior history remains.
5. **Given** a delegation has spending above its limit, **When** the period is
   reviewed, **Then** the entry is allowed, the member receives a warning, and
   the delegation is flagged as overspent.
6. **Given** a delegation contains multiple categories, **When** a member
   moves planned funds between them, **Then** the reallocation is allowed
   within the delegation's total limit and is recorded in its activity history.
7. **Given** multiple members have delegations using the same category, **When**
   the manager views household reports, **Then** each entry is attributed to
   its delegation and counted exactly once.
8. **Given** a manager opts in to a fixed monthly delegation, **When** a new
   month begins, **Then** the next period is created with the same limit and
   scope unless the manager pauses or revokes future periods.
9. **Given** a delegation is over its limit, **When** the manager views the
   dashboard, **Then** the delegation is highlighted without opening reports,
   and the manager can see the amount over and when it went over.

---

### User Story 4 - Use the Profile Menu (Priority: P2)

After sign-in, every page provides a top-right profile menu with the user's
photo or initials, display name, and role. The menu provides Edit profile,
Language, Help, and Sign out. A user can update their display name, photo, and
password under the same rules as Feature 001.

**Why this priority**: A consistent profile menu makes identity, role, and
essential account actions available throughout the application.

**Independent Test**: Visit every signed-in page at desktop and phone widths;
open and operate the profile menu by keyboard and touch, and verify each menu
action reaches the corresponding workflow.

**Acceptance Scenarios**:

1. **Given** any signed-in page, **When** the user views the page, **Then** the
   profile menu shows their avatar or initials, display name, and role badge.
2. **Given** the profile menu is closed, **When** the user opens it by keyboard
   or pointer, **Then** Edit profile, Language, Help, and Sign out are
   accessible by keyboard and have accessible names.
3. **Given** a user edits their profile on a phone, **When** the menu is opened,
   **Then** it fits the viewport and its controls are practical to operate.
4. **Given** a user submits a valid profile or password change, **When** the
   change is saved, **Then** Feature 001's validation and session-security
   behavior is preserved.

---

### User Story 5 - Switch Between Bahasa Indonesia and English (Priority: P2)

Users can choose Bahasa Indonesia or English before and after sign-in. Their
choice is remembered for the current device before sign-in and saved to their
account after sign-in. Names and notes they enter remain exactly as typed.

**Why this priority**: Both languages are required throughout the financial
workflow, not only on selected pages.

**Independent Test**: Exercise sign-in and core workflows in both languages,
switch language during an unsaved form, and verify saved preference,
translation coverage, and preservation of entered financial data.

**Acceptance Scenarios**:

1. **Given** a visitor has no saved language choice, **When** they open the
   sign-in page, **Then** the interface uses a supported browser language or
   defaults to Bahasa Indonesia.
2. **Given** a user is filling in a form, **When** they switch language,
   **Then** with JavaScript available, all entered and unsaved non-password
   input remains on the same page; without JavaScript, it is preserved or the
   user is warned before it is lost. Password fields are never preserved or
   refilled, and the user is warned before a switch clears one.
3. **Given** a user selects a language while signed in, **When** they return
   later on a device whose browser preference differs, **Then** their saved
   account language takes precedence; if no account language was saved, the
   device's current selection becomes the initial account language.
4. **Given** a translation is missing, **When** the translation quality check
   runs, **Then** the check reports the missing translation and the interface
   never displays a raw translation key.
5. **Given** a user has entered a name or note, **When** it is displayed in
   either language, **Then** its content is unchanged; money remains IDR in
   the documented format and dates follow the selected language.

---

### User Story 6 - Find Help for a Role and Workflow (Priority: P2)

Managers and members can use a bilingual help center, contextual help, and an
optional first-run tour. Empty pages explain a useful next step and link to
relevant help. Help content never includes private user data.

**Why this priority**: Guided explanations reduce entry mistakes and help each
role understand its permitted workflows.

**Independent Test**: As both roles and in both languages, locate module
guidance, open field explanations with pointer and keyboard, use an empty
state's help link, and replay or disable the tour.

**Acceptance Scenarios**:

1. **Given** a manager or member opens the help center, **When** they choose a
   module, **Then** they receive guidance written for their role and language.
2. **Given** an important field has contextual help, **When** the user opens
   it by pointer, touch, or keyboard, **Then** an accessible explanation,
   example, and applicable rule are provided.
3. **Given** a user enters a module for the first time, **When** the optional
   tour is offered, **Then** they can take it, replay it later, or turn it off.
4. **Given** a page has no records, **When** the user views the empty page,
   **Then** it explains what to do next and links to matching help without
   exposing private data.

---

### User Story 7 - Work in a Clear, Responsive Interface (Priority: P3)

Users get a consistent visual system, readable dashboard summaries, and
efficient common actions. Keyboard, touch, reduced-motion preferences, and
operation without JavaScript remain supported.

**Why this priority**: A clearer and more interactive presentation improves
daily usability after the security and household workflows are reliable.

**Independent Test**: Complete the representative monthly-entry task with
JavaScript enabled and disabled, at phone and desktop widths, and with reduced
motion enabled; compare steps with the Feature 001 baseline.

**Acceptance Scenarios**:

1. **Given** a manager views the dashboard, **When** summaries are displayed,
   **Then** they include budget progress, monthly cash flow, category spending,
   upcoming bills, and delegated-budget status with accessible text or table
   alternatives.
2. **Given** a user performs a common entry or review action, **When** they
   add, edit, filter, or sort information, **Then** the action is understandable
   and does not require a full page reload when the enhancement is available.
3. **Given** JavaScript is unavailable, **When** a user performs a core create,
   read, update, or delete action, **Then** the action remains available.
4. **Given** the user prefers reduced motion, **When** they use the interface,
   **Then** motion is absent or reduced without hiding information or controls.

---

### Edge Cases

- A member signs in on two devices and is deactivated in between; the next
  protected request on either device denies access.
- A delegation is revoked while its member is filling in a form; submission is
  re-authorized and cannot save after revocation.
- A delegation period ends with an overspend; its final entries and overspend
  warning and flag remain in reports.
- A manager pauses or revokes a recurring delegation before its next period;
  no later period is created, while completed-period history remains.
- A category is renamed, retired, or replaced after a delegation is created;
  historical entries and delegation scope remain identifiable and do not
  silently widen.
- A member requests a direct URL or identifier outside their delegation;
  denial does not disclose whether the record exists.
- A member attempts to change their own role or another member's role; the
  action is refused and the single-manager rule is preserved.
- A language is switched mid-form; with JavaScript, entered and unsaved
  non-password input remains on the same page; without JavaScript, it is
  preserved or the user is warned before loss. Password fields are never
  preserved or refilled, and the user is warned before a switch clears one.
- A translation is missing; automated checks fail and a raw key is never shown.
- A household contains only its manager; the manager's workflows remain
  complete without member-only controls.
- Several members have delegations that include the same category; amounts
  remain separately scoped and are counted once in consolidated reports.
- A member with history is removed; deactivation is preferred and history is
  retained.
- A stale form is submitted after a role change, deactivation, or delegation
  revocation; authorization is rechecked at submission.
- The requested post-sign-in return target is external, malformed, or points
  back to sign-in; it is rejected in favor of a safe internal destination.
- The failed-attempt limit is reached for an existing and a nonexistent
  account; public responses do not reveal account existence.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: A supported setup step MUST create the single household and its
  manager on a fresh installation, and MUST refuse to run when a household
  already exists.
- **FR-002**: The first-household setup step MUST NOT be reachable through the
  public interface.
- **FR-003**: The application MUST maintain exactly one household and exactly
  one manager for that household. Handing the manager role to another person is
  out of scope for Feature 002.
- **FR-004**: Public sign-up MUST NOT be available. Only the manager may create
  or invite member accounts.
- **FR-005**: The manager MUST be able to create or invite members with a
  display name and unique household username. Member sign-in MUST use a
  password; a personal email address MUST NOT be required.
- **FR-006**: The manager MUST be able to deactivate, reactivate, and reset a
  member account. Deactivation MUST prevent sign-in without deleting history.
- **FR-007**: Existing Feature 001 data and staging user ID 1 MUST become the
  household's data and manager context through an explicit, auditable mapping.
  No record may change ownership silently. The private external SQL seed MUST
  target the household model. Production is expected to be a fresh combined
  001 + 002 release with no real Feature 001 financial data to migrate.
- **FR-008**: The application MUST allow users to sign out from every signed-in
  page and MUST end the server-side session.
- **FR-009**: A signed-out user requesting a protected page MUST be sent to
  sign-in and returned to the originally requested safe internal page after
  successful sign-in. Unsafe and external return targets MUST be rejected.
- **FR-010**: Repeated failed sign-ins MUST be throttled or locked out by both
  account and attempt source. Source identification MUST rely on trusted
  hosting or proxy information, not arbitrary client-supplied forwarding
  values. Responses MUST NOT reveal whether an account exists. The plan MUST
  define the attempt thresholds, cooldowns, and lockout-recovery policy before
  implementation.
- **FR-011**: Every request, including full-page, partial/asynchronous, and
  state-changing requests, MUST be authorized against the household, the user's
  role, account status, and active delegations; hiding controls MUST NOT
  substitute for authorization. The manager MUST be able to access all
  household records. State-changing requests MUST be protected against
  cross-site request forgery. Sessions MUST be rotated on sign-in and whenever
  a user's role or delegations change. A member whose access is removed MUST
  be denied and signed out on their next request. Session cookies MUST use
  `Secure`, `HttpOnly`, and `SameSite` flags. Sensitive financial data MUST
  NOT appear in public pages, URLs, error messages, analytics, or logs. The
  plan MUST define session expiration/idle-timeout behavior and the `SameSite`
  cookie mode before implementation.
- **FR-012**: Each delegation MUST identify its member, period, limit, and
  allowed subset of cost categories and/or specific recurring bills. The
  manager MAY opt into automatic monthly renewal with the same limit and scope;
  the manager MUST be able to pause or revoke future periods. The plan MUST
  specify the time zone and inclusive/exclusive start and end boundaries used
  to determine whether a delegation period is active.
- **FR-013**: A member MUST read and write only delegated budgets and their
  related spending or bill-payment records. Feature 002 delegations MUST NOT
  grant access to salary, payslips, income, accounts and balances, rentals,
  zakat, goals, other members' delegations, or a manager's other budgets.
  Members MUST NOT keep a personal financial ledger hidden from the manager.
- **FR-014**: A member MUST be able to record actual spending and bill payments
  within an active delegation and see its remaining amount, progress, and
  applicable overspend notice.
- **FR-015**: Spending above a delegation's limit MUST be allowed, show a
  warning to the member, and flag the delegation as overspent. The entry MUST
  remain visible in manager details and household reports. The manager MUST
  see the flagged delegation on the dashboard, in the delegation list, and in
  its detail view without opening reports; the flag MUST show the amount over
  the limit and when it went over. The flag MUST clear only when spending
  returns within the limit, and clearing MUST be recorded in the activity log.
- **FR-016**: Members MAY reallocate planned amounts between categories already
  included in their active delegation, provided the overall delegation limit
  does not change. Each reallocation MUST be recorded with its actor and time,
  and MUST NOT expand the delegated categories or recurring bills.
- **FR-017**: The manager MUST see complete detail for each delegation,
  including member line items, who entered or changed them, and when, with a
  per-delegation activity log.
- **FR-018**: Household reports MUST include delegated spending exactly once
  and distinguish each delegation's activity for the manager. Member-facing
  progress MUST be limited to the member's own active delegations and MUST NOT
  reveal private account details.
- **FR-019**: Delegations MUST be changeable and revocable by the manager.
  Revocation MUST immediately prevent new member reads and writes on the next
  request, stop future periods in a recurring delegation, and preserve history
  and correct reports.
- **FR-020**: Each household record MUST retain its creator and creation time,
  plus its most recent changer and change time. Each delegation change MUST
  record its actor and time.
  If a legacy record's human actor is unknown, its migration attribution MUST
  be explicitly marked rather than fabricated. Revocation MUST preserve this
  activity history.
- **FR-021**: Members MUST NOT be able to grant themselves roles, change another
  member's role, or access records outside their current delegation through
  direct links or identifiers.
- **FR-022**: Every signed-in page MUST display a profile menu with the user's
  avatar or initials, display name, and role badge. The menu MUST provide Edit
  profile, Language, Help, and Sign out.
- **FR-023**: Users MUST be able to update display name, photo, and password
  using the corresponding Feature 001 validation and security rules. The menu
  MUST be keyboard-accessible and usable on phone screens.
- **FR-024**: The interface MUST be available in Bahasa Indonesia (`id`) and
  English (`en`). Users MUST be able to switch language on sign-in and in the
  profile menu.
  With JavaScript available, switching MUST keep all entered and unsaved
  non-password input on the same page. Without JavaScript, switching MUST
  preserve that input or warn the user before it is lost. Password fields MUST
  never be preserved or refilled; the user MUST be warned before a switch
  clears one.
- **FR-025**: Before sign-in, the language choice MUST be remembered on the
  device. Its default MUST match the browser's preferred language when its
  primary language is English (`en`) or Bahasa Indonesia (`id`), regardless of
  region subtag; otherwise, including when no supported preference is
  available, it MUST default to Bahasa Indonesia. After sign-in, an existing
  per-user language choice MUST take precedence; if none exists, the device's
  current selection MUST become the user's initial choice. The selected
  language MUST be saved per user.
- **FR-026**: Every interface string, validation message, notice or email,
  help text, page title, and accessible label MUST have both translations.
  Automated checks MUST detect missing translations, and raw translation keys
  MUST never be displayed.
- **FR-027**: Money MUST remain in IDR using one documented format. The plan
  MUST document concrete currency and date-format examples for both languages,
  including currency placement, digit grouping, decimal separators, and date
  order. Dates and month names MUST follow the selected language. User-entered
  financial data MUST NOT be machine-translated; names and notes MUST be
  displayed exactly as entered.
- **FR-028**: The help center MUST provide concise manager and member guidance
  for budgets, bills, transactions, accounts, payslips, rentals, zakat
  estimates, goals, reports, and delegations.
- **FR-029**: Important fields MUST provide accessible contextual help with an
  explanation, example, and applicable rule (such as planned versus actual or
  due date versus paid date), operable by pointer, touch, and keyboard.
- **FR-030**: An optional first-run tour MUST be offered for each role and be
  replayable or disableable. Empty pages MUST explain the next step and link to
  relevant help. Help MUST be bilingual and MUST NOT include private user data.
- **FR-031**: The interface MUST use a consistent visual system for color,
  typography, spacing, and components; support light and dark themes; and
  retain usable phone and desktop layouts.
- **FR-032**: The manager dashboard MUST summarize budget progress, monthly cash
  flow, spending by category, upcoming bills, and delegated-budget status.
  Over-limit delegations MUST be highlighted there. Charts and summaries MUST
  have accessible text or table alternatives.
- **FR-033**: Common actions MUST support quick add, inline edit, filtering,
  sorting, and clear success/error feedback, including confirmation toasts.
  Motion MUST be brief and respect reduced-motion preferences.
- **FR-034**: Core create, read, update, and delete actions MUST remain usable
  if JavaScript fails, including member-account management, delegation
  creation/change/revocation, spending and bill-payment records, and profile
  updates. Sign-in, sign-out, and language selection MUST also remain usable
  without JavaScript. Enhanced interactions MUST be progressive enhancements
  and MUST NOT be prerequisites for these actions.
- **FR-035**: Every page MUST conform to WCAG 2.2 Level AA, including visible
  focus, accessible names, keyboard operation, and reduced-motion support.
- **FR-036**: Feature 001 and Feature 002 MUST be released to production
  together. The private external SQL seed MUST be updated for the household model;
  no real production financial-data migration is expected before that release.

### Release-Readiness Requirements Carried Over from 001

- **RR-001**: Shared caches MUST NOT store authenticated, personalized, or HTML
  responses in any environment. The production Cloudflare caching policy MUST
  enforce this rule. Static assets may be cached only when they are not gated.
- **RR-002**: The production JavaScript asset `app.js` MUST be served as
  `text/javascript`.
- **RR-003**: Release cutover and rollback scripts MUST be corrected and
  verified to preserve each environment's access controls, private-file
  protections, cache policy, and unrelated site paths.
- **RR-004**: Host operational scripts MUST NOT rely on process substitution
  (`<(...)` or `>(...)`) because the host does not provide `/dev/fd`.
- **RR-005**: Any front-end libraries used MUST be vendored with pinned
  versions, checksums, and license records, served from the application's own
  origin, and compatible with a same-origin Content Security Policy.

### Constitution 3.0.0 compliance gaps inherited from 001

| Feature 001 gap verified on staging | Feature 002 requirement that closes the gap |
|---|---|
| First user was created with a one-off script; there is no supported household bootstrap. | FR-001 to FR-003 provide guarded, non-web setup for exactly one household and manager. |
| No sign-out control; the server session is not ended through the UI. | FR-008 requires sign-out on every signed-in page and server-side session termination. |
| Signed-out protected pages return a bare 401 instead of returning the user to sign-in. | FR-009 requires sign-in and a safe internal return destination. |
| Sign-in attempts are not throttled. | FR-010 requires account-and-source throttling or lockout without account enumeration. |
| Ownership is one-person and `owner_id`-based, with no household or member role. | FR-003 to FR-007 establish the one-household manager/member model and explicitly map existing data. |
| Records do not consistently identify who created or last changed them. | FR-017, FR-020, and FR-019 require actor/time detail, persistent activity history, and revocation history. |
| The interface is English-only. | FR-024 to FR-027 require complete Bahasa Indonesia and English support and localized dates. |
| There is no contextual help. | FR-028 to FR-030 require role-specific help, field guidance, tours, and helpful empty states. |

## Key Entities *(include if feature involves data)*

- **Household**: The single financial unit served by the installation; has one
  manager and may have members.
- **User account**: A manager or member identity with a display name, sign-in
  identifier, account status, role, and language preference. Member accounts
  use a unique household username and password; a personal email is not
  required.
- **Invitation**: A manager-issued means for a member to establish or activate
  an account; it does not provide public sign-up.
- **Delegation**: A manager-granted, member-specific budget scope with period,
  limit, selected categories and/or recurring bills, optional monthly renewal,
  status, overspend flag, and history. An active flag includes the over-limit
  amount and when spending first exceeded the limit; clearing it is recorded in
  the activity history.
- **Budget category and recurring bill**: Existing household budget scope
  elements that a manager may include in a delegation.
- **Spending or bill-payment record**: An actual entry associated with the
  household and, when applicable, a delegation; visible only according to
  current permissions.
- **Activity record**: A time-ordered history of who created or changed a
  record or delegation, including revocation, retained after access changes.
- **Language preference**: The selected interface language for a user or,
  before sign-in, the current device.
- **Help content**: Bilingual module guides, contextual explanations, and
  first-run tour material tailored to manager and member roles.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: On a fresh installation, the supported setup establishes exactly
  one household and one manager; a second attempt is refused without changing
  any data, and no public route can invoke setup.
- **SC-002**: Every protected-page sign-out test ends the server session, and
  every signed-out protected-page test returns the user to sign-in and then to
  the requested safe internal destination.
- **SC-003**: At the configured attempt limit, failed sign-ins are throttled or
  blocked by account and source, and test responses for existing and
  nonexistent accounts are indistinguishable in account-existence disclosure.
- **SC-004**: All tested member requests outside active delegation scope,
  including direct-link and identifier attempts, are denied without exposing
  protected contents; revoked access is denied on the next request on every
  device.
- **SC-005**: Manager reports reconcile to the delegated spending records with
  zero double-counted entries, and every tested delegation or financial change
  has a visible actor and time.
- **SC-006**: Every interface string and accessible label has both language
  versions; a deliberately missing translation is caught by an automated
  check, and no raw key is shown to a user.
- **SC-007**: Every page conforms to WCAG 2.2 Level AA; the check includes
  keyboard access, visible focus, accessible names, and reduced-motion
  preferences.
- **SC-008**: Sign-in, sign-out, language selection, and core create, read,
  update, and delete tasks for member accounts, delegations, spending and
  bill-payment records, and profile updates can be completed with JavaScript
  disabled.
- **SC-009**: Core pages work at 360 CSS pixels wide without horizontal
  scrolling.
- **SC-010**: The same representative monthly entry task requires fewer
  discrete user actions than the measured Feature 001 baseline.
- **SC-011**: In usability testing, at least 90% of representative managers
  and members find relevant help and complete a common role-appropriate task
  without exposing private data.
- **SC-012**: The production release check verifies the Cloudflare cache
  policy, JavaScript media type, corrected cutover/rollback scripts, and host
  script compatibility before the combined 001 + 002 release.
- **SC-013**: The manager can identify every over-limit delegation from the
  dashboard in one view, see the amount over and when it first exceeded the
  limit, and verify that a cleared flag has a corresponding activity-log entry.

## Assumptions

- One application installation serves one household, not multiple households.
- The manager remains the only manager for the household. Role handoff is out
  of scope.
- Member accounts use unique household usernames and passwords; a personal
  email address is not required.
- Managers may create an account with an initial password or issue an
  invitation. Invitation delivery and expiration details are implementation
  choices for the plan; public self-registration is not allowed.
- Feature 001 password validation remains the baseline for initial and reset
  passwords.
- The operator's account (user ID 1) becomes the manager for existing staging
  data. Existing records map explicitly to the new household; unknown
  historical actor details are not fabricated.
- Production is provisioned as a fresh combined 001 + 002 release. The private
  external SQL seed is revised for the household model; there is no real
  production financial data to migrate before release.
- The plan will document how WCAG 2.2 Level AA conformance is assessed.
- The plan will document failed-attempt thresholds, cooldowns, and lockout
  recovery for account and source throttling.
- The 90% usability target applies to a representative sample of managers and
  members performing role-appropriate common tasks.
- Category retirement or renaming does not silently broaden an existing
  delegation; the manager must explicitly revise its scope.
- A recurring monthly delegation applies its fixed limit to each month's
  separate period; unused funds do not carry forward.
- The Feature 001 baseline for a typical monthly entry is measured using the
  same task and action-count definition before comparing Feature 002. The
  baseline result is recorded with Feature 002 validation; Feature 001 records
  are not rewritten.
- Spending above the delegation limit is allowed with a warning and overspend
  flag. Members may reallocate planned amounts among already-delegated
  categories without changing the overall limit.

## Out of Scope

- More than one household or collaboration between households.
- Public sign-up.
- Handing the manager role to another person.
- Shared custody or delegation of salary records.
- A member-private financial ledger hidden from the household manager.
- Native mobile applications, push notifications, and languages other than
  Bahasa Indonesia and English.
- Direct bank integrations, investment trading, and tax filing.
- Near-limit or percentage-based budget alerts, and budget-alert delivery by
  email, SMS, or push notification.
- Importing workbooks through the application; the historical seed remains a
  private external preparation process.
