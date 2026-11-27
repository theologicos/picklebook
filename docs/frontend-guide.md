# Frontend guide

What the backend gives each page and what every form has to send. The backend is
done and tested (`php artisan test`). Everything left is Blade views.

To see every route: `php artisan route:list --except-vendor`.

---

## 1. How the existing frontend works

Stack: **Blade + Tailwind v4 + Alpine.js**, built with Vite (`npm run dev`). No SPA, no API:
every form is a normal `POST` that redirects back with a message.

### Layouts (already built)

| Layout | Use for | Props / slots |
|---|---|---|
| `<x-layouts.app>` | Every player-facing page | `title`, `description`, `full` (true = no container, for full-width pages like the homepage) |
| `<x-layouts.admin>` | Every page under `/admin` | `title`; optional `<x-slot:actions>` for buttons next to the heading |

Both layouts already render `<x-flash />`, so success and error messages show up without extra work.

### Components (already built)

| Component | What it does |
|---|---|
| `<x-field name label type value hint>` | Label + input + validation error. Refills itself with `old()` after a failed submit. |
| `<x-password name label hint autocomplete>` | Password input with a show/hide toggle. |
| `<x-form-group name label hint>` | Label + error wrapper for anything else (selects, checkboxes, radio groups). |
| `<x-badge color>` | Status pill. Colours: `green`, `amber`, `red`, `blue`, `gray`. |
| `<x-flash />` | Session messages (already in both layouts). |
| `<x-logo />` | Pickleball SVG. |

CSS classes in `resources/css/app.css`: `btn` + `btn-primary` / `btn-ball` / `btn-secondary` / `btn-danger` / `btn-sm`,
`input`, `label`, `card`, `badge-*`. Colours: `brand-50…950` (court green), `ball-300…500` (pickleball yellow).

Look at `auth/login.blade.php`, `auth/register.blade.php` and `admin/dashboard.blade.php` for the house style.

### Helpers you'll use everywhere

```blade
@peso($booking->total_amount)                       {{-- ₱1,250 --}}
{{ \App\Support\Format::hour(18) }}                 {{-- 6 PM --}}
{{ \App\Support\Format::range($start, $end) }}      {{-- 6:00 PM – 8:00 PM --}}
{{ \App\Support\Format::date($moment) }}            {{-- Mon, Nov 3 --}}
{{ \App\Support\Format::dateLong($moment) }}        {{-- Monday, November 3, 2026 --}}
{{ \App\Support\PhoneNumber::format($user->mobile_number) }}  {{-- 0917 123 4567 --}}
```

Every status is an enum with `label()` and (for statuses) `color()`, so badges are one line:

```blade
<x-badge :color="$booking->status->color()">{{ $booking->status->label() }}</x-badge>
<x-badge :color="$booking->payment_status->color()">{{ $booking->payment_status->label() }}</x-badge>
```

Enums: `AppointmentStatus`, `PaymentStatus`, `PaymentMethod` (label only), `OpenPlaySessionStatus`,
`OpenPlayEntryStatus`, `SkillLevel` (label only).

`$business` is available in **every** view (shared in `AppServiceProvider`):
`name()`, `address()`, `contactNumber()`, `openingHoursLabel()`, `gcashNumber()`, `gcashAccountName()`,
`hasGcash()`, `allowPayAtCourt()`, `maxDuration()`, `holdMinutes()`, `cancellationHours()`, `messengerUrl($ref)`.

### Rules for every form

- Always include `@csrf`.
- Settings and the booking reschedule use `PUT`, and court update/toggle use `PATCH`, so add `@method('PUT')` or `@method('PATCH')`.
- **Two kinds of error:**
  - Field problems (missing value, bad number) come back in `$errors`. `<x-field>` shows them automatically.
  - Business-rule problems ("that slot was just taken", "session is full") come back as `session('error')` and appear through `<x-flash />`. Don't try to show these next to a field.
- Bookings are looked up by their **reference code**, not the id: `route('bookings.show', $booking)` gives `/bookings/PB-7K3QX2`. Just pass the model.
- Wrap all visible text in `__('...')`. Players can switch to Filipino later, once `lang/fil.json` exists.

---

## 2. Shared pieces to add first

1. **Homepage**: `welcome.blade.php` is still Laravel's default page. Replace it with `<x-layouts.app :full="true">` and link to `route('book')` and `route('open-play.index')`.
2. **Player header links**: in `components/layouts/app.blade.php`, add to `$links`:
   - Book a court → `route('book')`
   - Open play → `route('open-play.index')`
   - My bookings → `route('bookings.index')` (only when logged in)
3. **Admin sidebar**: in `components/layouts/admin.blade.php`, add to `$nav` (use `request()->routeIs('admin.bookings.*')` and similar for `active`):
   - Bookings → `route('admin.bookings.index')`. The number waiting for verification can go in `'badge'` (`Appointment::awaitingVerification()->count()`).
   - Courts → `route('admin.courts.index')`
   - Open play → `route('admin.open-play.index')`
   - Settings → `route('admin.settings.edit')`
4. **Language switch** (optional): a small form in the footer:
   ```blade
   <form method="POST" action="{{ route('locale.switch', app()->getLocale() === 'en' ? 'fil' : 'en') }}">
       @csrf
       <button>{{ app()->getLocale() === 'en' ? 'Filipino' : 'English' }}</button>
   </form>
   ```

---

## 3. Player pages

### 3.1 Court schedule: `book/index.blade.php`

`GET /book?date=2026-11-30` → `route('book', ['date' => ...])`. Open to guests.

| Variable | Type | Notes |
|---|---|---|
| `$date` | Carbon | Day being shown. Bad or out-of-range dates fall back to the nearest valid day. |
| `$dates` | Collection of Carbon | Today up to the last bookable day, for a day picker. Link each to `route('book', ['date' => $d->toDateString()])`. |
| `$grid` | Collection | One item per active court (see below). |

Each `$grid` item: `['court' => Court, 'slots' => [...]]`. Each slot:

```php
[
  'hour' => 18,
  'start' => Carbon,
  'state' => 'available' | 'booked' | 'past' | 'open_play',
  'appointment' => ?Appointment,            // set when booked
  'open_play_session' => ?OpenPlaySession,  // set when open_play
]
```

- `available` → link to `route('bookings.create', ['court' => $court->id, 'date' => $date->toDateString(), 'hour' => $slot['hour']])`.
- `open_play` → link to `route('open-play.show', $slot['open_play_session'])`.
- `booked` / `past` → not clickable.
- ⚠️ `appointment` has its `user` loaded. **Don't show who booked** on this public page.
- Price per hour: `$court->hourly_rate`. Peak hours use `$court->effectivePeakRate()`. `$court->hasPeakPricing()` tells you whether to mention peak pricing.

### 3.2 Confirm booking: `book/create.blade.php`

`GET /book/new?court=1&date=2026-11-30&hour=18`. **Requires login.** Guests are sent to log in and come back here afterwards (the login page already shows a note about this).
If the slot is no longer bookable, the controller redirects back to the schedule with a flash error.

| Variable | Type | Notes |
|---|---|---|
| `$court` | Court | |
| `$start` | Carbon | Start of the chosen slot. |
| `$maxHours` | int | Longest booking possible from this slot (1+). |
| `$quotes` | Collection `[hours => price]` | Total price for each length, e.g. `[1 => 300, 2 => 700]`. Show it live with Alpine as the player picks a length. |

Form: `POST route('bookings.store')`

| Field | Value |
|---|---|
| `court_id` | `$court->id` (hidden). ⚠️ The query string calls it `court`, the form calls it `court_id`. |
| `date` | `$start->toDateString()` (hidden) |
| `hour` | `$start->hour` (hidden) |
| `hours` | 1 … `$maxHours` |
| `payment_method` | `gcash` or `cash`. Only offer `cash` if `$business->allowPayAtCourt()`, and only offer `gcash` if `$business->hasGcash()`. |
| `notes` | optional, max 500 |

On success → redirects to the booking page.

### 3.3 My bookings: `bookings/index.blade.php`

`GET /bookings` (login). Variables: `$upcoming`, `$past`, both lists of `Appointment` with `court` loaded.
Link each to `route('bookings.show', $booking)`.

### 3.4 Booking detail: `bookings/show.blade.php`

`GET /bookings/{reference_code}` (login, only the owner. Anyone else gets a 404).

| Variable | Type | Notes |
|---|---|---|
| `$booking` | Appointment | `court` loaded |
| `$breakdown` | list of `['hour' => 17, 'rate' => 450, 'peak' => true]` | Price per hour. Always adds up to `$booking->total_amount`. |

What to show depends on the booking:

| Check | Show |
|---|---|
| `$booking->isAwaitingPayment()` | GCash instructions: send `@peso($booking->total_amount)` to `$business->gcashNumber()` (`$business->gcashAccountName()`) before `$booking->holdExpiresAt()`, then the reference form below. |
| `$booking->isAwaitingVerification()` | "We're checking your payment". |
| `$booking->isCancelled()` | Cancelled notice. |
| `$booking->canBeCancelledByClient()` | Cancel button. |
| always | Reference code, a Messenger link `$business->messengerUrl($booking->reference_code)` (may be null) |

Forms:
- Pay: `POST route('bookings.payment', $booking)`, field `gcash_reference` (10–20 digits; spaces are fine).
- Cancel: `POST route('bookings.cancel', $booking)`, no fields. Add a confirm step.

### 3.5 Open play list: `open-play/index.blade.php`

`GET /open-play` (open to guests).

| Variable | Type | Notes |
|---|---|---|
| `$sessions` | Collection of OpenPlaySession | Upcoming and live, `court` loaded, `joined_count` set. |
| `$mine` | Collection keyed by session id | The player's own sign-ups: `$mine->has($session->id)` → show "You're in". Empty for guests. |

Per session: `title`, `starts_at`, `ends_at`, `fee_per_player`, `skill_level->label()`, `status->label()/color()`,
`$session->spotsLeft()`, `$session->isFull()`.

### 3.6 Open play session: `open-play/show.blade.php`

`GET /open-play/{id}` (open to guests).

| Variable | Type | Notes |
|---|---|---|
| `$session` | OpenPlaySession | `court` loaded |
| `$queue` | Collection of OpenPlayEntry | Waiting line in order, `user` loaded |
| `$currentGame` | ?OpenPlayGame | `entries.user` loaded: the 4 players on court |
| `$entry` | ?OpenPlayEntry | The player's own sign-up, or null |
| `$position` | ?int | Place in the queue (1 = next), or null |

Actions (all `POST`, the backend refuses anything that isn't allowed and flashes the reason):

| When | Form |
|---|---|
| No `$entry` and `$session->isJoinable()` and not full | `route('open-play.join', $session)` with `payment_method` (`gcash`/`cash`) |
| `$entry->payment_method` is GCash and `$entry->payment_status` is unpaid | `route('open-play.payment', $entry)` with `gcash_reference` |
| `$entry->status` is `registered`, paid, session live | `route('open-play.queue', $entry)`: back in line |
| `$entry->status` is `waiting` | `route('open-play.step-out', $entry)`: take a break |
| `$entry` not `playing` | `route('open-play.leave', $entry)` |

The page doesn't update by itself. A simple `<meta http-equiv="refresh" content="30">` while the session is live is enough for now.

### 3.7 Register: already updated

`auth/register.blade.php` now also sends `password_confirmation`. Nothing else to do.

---

## 4. Admin pages (all under `/admin`, all route names start with `admin.`)

Use `<x-layouts.admin :title="...">` for every page.

### 4.1 Bookings list: `admin/bookings/index.blade.php`

`GET route('admin.bookings.index', ['filter' => 'verify'])`

| Variable | Notes |
|---|---|
| `$bookings` | Paginated, `court` + `user` loaded. Render `{{ $bookings->links() }}`. |
| `$filter` | `verify`, `upcoming` (default), `cancelled` or `all`. Use it for tabs. |
| `$verifyCount` | Number waiting for payment check, for the "To verify" tab. |

Row actions:
- Confirm payment: `POST route('admin.bookings.confirm', $booking)`. Show it for `isAwaitingVerification()` (check `gcash_reference`) and for unpaid cash bookings.
- Move: link to `route('admin.bookings.edit', $booking)`
- Cancel: `POST route('admin.bookings.cancel', $booking)` (staff can cancel any time; paid bookings keep `Paid` so refunds are visible)

Header action (`<x-slot:actions>`): "New booking" → `route('admin.bookings.create')`.

### 4.2 New booking (walk-in / phone): `admin/bookings/create.blade.php`

`GET route('admin.bookings.create', ['court' => 1, 'date' => '2026-11-30', 'hour' => 18])`. The query values are optional pre-fills.

| Variable | Notes |
|---|---|
| `$courts` | Active courts |
| `$paymentMethods` | `PaymentMethod::cases()` |
| `$selected` | `['court' => ..., 'date' => ..., 'hour' => ...]` from the query string (may be empty) |

Form: `POST route('admin.bookings.store')`

| Field | Notes |
|---|---|
| `court_id`, `date` (Y-m-d), `hour` (0–23), `hours` | Staff may book times that already started. |
| `payment_method` | `gcash` / `cash` |
| `paid` | checkbox, `value="1"` |
| `customer_mobile` | required. An existing player with this number is reused. Otherwise a new account is created. |
| `customer_first_name`, `customer_last_name` | optional, only used for new customers |
| `notes` | optional |

### 4.3 Move booking: `admin/bookings/edit.blade.php`

`GET route('admin.bookings.edit', $booking)`. Variables: `$booking` (`court`, `user` loaded), `$courts`.

Form: `POST route('admin.bookings.update', $booking)` + `@method('PUT')`. Fields `court_id`, `date`, `hour`, `hours`, `notes`.
The price is recalculated. Cancelled bookings are refused.

### 4.4 Courts: `admin/courts/index.blade.php`, `create.blade.php`, `edit.blade.php`

- Index: `$courts`, each with `upcoming_bookings_count`. Toggle button: `POST route('admin.courts.toggle', $court)` + `@method('PATCH')`.
- Create: `$court` (a blank court with `is_active = true`) → `POST route('admin.courts.store')`
- Edit: `$court` → `POST route('admin.courts.update', $court)` + `@method('PUT')`

Fields: `name` (unique), `description`, `hourly_rate`, `peak_hourly_rate` (blank = same as normal rate), `is_active` (checkbox, `value="1"`).
Create and edit can share one `_form.blade.php` partial, since both receive `$court`.

### 4.5 Open play list: `admin/open-play/index.blade.php`

`$sessions`: paginated, newest first, `court` loaded, `joined_count` set. `{{ $sessions->links() }}`.
Header action: "Schedule open play" → `route('admin.open-play.create')`.

### 4.6 Schedule open play: `admin/open-play/create.blade.php`

Variables: `$courts`, `$skillLevels` (`SkillLevel::cases()`).

Form: `POST route('admin.open-play.store')`. Fields `court_id`, `title`, `date` (today or later), `hour`, `hours` (1–12),
`max_players` (4–40), `fee_per_player` (0–5000), `skill_level` (`all`/`beginner`/`intermediate`/`advanced`), `notes`.

### 4.7 Open play control room: `admin/open-play/show.blade.php`

| Variable | Notes |
|---|---|
| `$session` | `court` loaded |
| `$entries` | Everyone signed up (not left), `user` loaded, in sign-up order |
| `$queue` | Waiting line in order |
| `$currentGame` | ?OpenPlayGame with `entries.user` |

Buttons (all `POST`):

| When | Route |
|---|---|
| `scheduled` | `admin.open-play.start` ($session), `admin.open-play.cancel` ($session) |
| `scheduled` or `live` | `admin.open-play.close` ($session) |
| `live`, no `$currentGame`, 4+ in `$queue` | `admin.open-play.games.start` ($session): takes the next 4 |
| `$currentGame` | `admin.open-play.games.finish` ($currentGame) |
| entry `registered`, session `live` | `admin.open-play.entries.check-in` ($entry): marks paid and adds to queue |
| entry not `playing` | `admin.open-play.entries.remove` ($entry) |

For GCash sign-ups, show `$entry->gcash_reference` next to the check-in button so staff can match it to the payment.

### 4.8 Settings: `admin/settings/edit.blade.php`

`GET route('admin.settings.edit')`. `$settings` is an array with the current value of every key below.

Form: `POST route('admin.settings.update')` + `@method('PUT')`

| Field | Rule |
|---|---|
| `business_name` | required |
| `address`, `contact_number` | optional |
| `open_hour` | 0–23 |
| `close_hour` | 1–24, after `open_hour` |
| `peak_hours[]` | one checkbox per hour, `value` = the hour. `$settings['peak_hours']` is an int array. |
| `max_duration_hours` | 1–12 |
| `advance_booking_days` | 0–90 |
| `payment_hold_minutes` | 5–1440 |
| `cancellation_hours_before` | 0–168 |
| `allow_pay_at_court` | checkbox, `value="1"`. `$settings['allow_pay_at_court']` is a bool. |
| `gcash_number` | PH mobile number. Required if you want GCash payments. |
| `gcash_account_name` | required when `gcash_number` is filled |
| `messenger_page` | page name or link, any format |
| `default_locale` | `en` / `fil` |

### 4.9 Dashboard: already built

`$stats` also has `to_verify` and `open_play_hours_today` if you want more cards.

---

## 5. Gotchas

- Unticked checkboxes send nothing. The backend already treats a missing value as `false`, so just use `value="1"`.
- Use `old('field', $default)` on plain `<select>`s and radios so choices survive a failed submit (`<x-field>` already does this for inputs).
- Don't put personal details in links. Bookings are already addressed by reference code, not id.
- Unpaid GCash bookings are released automatically after `$business->holdMinutes()`. For a countdown, use `$booking->holdExpiresAt()`.
- Times are Asia/Manila. Carbon dates from the backend are already in that timezone.
- Every action is protected on the backend (login, admin, ownership, business rules). Hiding a button is only UX. The backend still refuses the action if someone sends it anyway.

## 6. Suggested order

1. Header and sidebar links, homepage
2. `book/index` → `book/create` → `bookings/show` → `bookings/index` (the main player flow)
3. `admin/bookings/index`, then `admin/courts/*`, then `admin/settings/edit` (the owner needs these to set up)
4. `admin/bookings/create` and `edit`
5. Open play: player pages, then the admin control room
