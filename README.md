# Booking API

A REST API for appointment booking (clinics, salons, coaches, studios). Customers browse services, see free time slots and book; the owner manages services, working hours, holidays and booking statuses.

Built with **Laravel 13**, **MySQL 8**, **Sanctum** (token auth), **PHPUnit**, **OpenAPI 3 / Swagger UI**, Docker (Laravel Sail) and GitHub Actions.

![API documentation](docs/screenshots/docs.png)

## Highlights

- **No double bookings.** The API only accepts a start time that the availability endpoint offers, and re-checks it inside a database transaction holding a row lock, so two simultaneous requests for the same time cannot both succeed. Back-to-back bookings are allowed; partial overlaps are not, even between services of different lengths.
- **Real availability logic.** Weekly working hours, holidays, per-service duration, a slot grid, minimum notice, a booking window, and cancelled bookings freeing their slot.
- **Clear contract.** Every business-rule failure returns `{ "message", "code" }` with a stable `code` (`slot_unavailable`, `cannot_cancel`, `invalid_status_transition`, ...). Validation errors are standard `422`s.
- **Booking lifecycle.** `pending -> confirmed -> completed`, and `pending/confirmed -> cancelled`; invalid transitions are rejected.
- **Secure by default.** Owner endpoints behind Sanctum bearer tokens, rate limiting (booking creation, login brute force), customers identify bookings only by a random reference code.
- **Documented and tested.** Interactive Swagger UI at `/docs`, plus a feature-test suite and CI on every push.

## Quick start

Requires Docker.

```bash
cp .env.example .env
docker run --rm -v "$(pwd)":/app -w /app composer install --ignore-platform-reqs   # first time only
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
```

- Documentation / try it out: <http://localhost/docs>
- Demo owner login: `owner@example.com` / `password` (development only, set `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env`)
- Tests: `./vendor/bin/sail test`

Seeded demo data: three services and a Sunday-Thursday 09:00-17:00 week.

## Endpoints

| | Method | Path | |
|---|---|---|---|
| Customer | GET | `/api/services` | Active services |
| | GET | `/api/services/{id}/availability?date=YYYY-MM-DD` | Free start times |
| | POST | `/api/bookings` | Create a booking |
| | GET | `/api/bookings/{reference}` | Look up a booking |
| | POST | `/api/bookings/{reference}/cancel` | Cancel your booking |
| Auth | POST | `/api/auth/login` | Owner token |
| Owner | CRUD | `/api/admin/services` | Services |
| | GET/PUT | `/api/admin/working-hours` | Weekly schedule |
| | GET/POST/DELETE | `/api/admin/holidays` | Days off |
| | GET | `/api/admin/bookings` | List, filter by `status`, `date`, `from`, `to` |
| | PATCH | `/api/admin/bookings/{id}/confirm \| complete \| cancel` | Status changes |

Full request/response schemas are in [`public/openapi.yaml`](public/openapi.yaml) (import it into Postman or Insomnia, or use `/docs`).

### Example

```bash
# 1. What is free on Monday?
curl "http://localhost/api/services/2/availability?date=2026-12-14"

# 2. Book 10:00
curl -X POST http://localhost/api/bookings -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"service_id":2,"starts_at":"2026-12-14 10:00","customer_name":"Sara Ahmad","customer_phone":"0791234567"}'

# 3. Same time again -> 409 {"message":"The requested time is not available.","code":"slot_unavailable"}
```

## How double booking is prevented

Overlapping time ranges cannot be enforced with a unique index, so `BookingService::create` runs in a transaction that first takes `SELECT ... FOR UPDATE` on that weekday's working-hours row. Concurrent requests for the same weekday queue up behind it; each one then runs the availability check against bookings already committed by the one before it. The same `AvailabilityService` produces the slots shown to customers and validates the booking, so what is offered is exactly what is accepted.

Trade-off: the lock serialises bookings for one weekday, which is fine for a single-location business. A multi-staff version would lock per staff member.

## Configuration

`.env` / `config/booking.php`: `APP_TIMEZONE`, `BOOKING_SLOT_STEP` (minutes between offered start times), `BOOKING_MIN_NOTICE` (minutes), `BOOKING_MAX_ADVANCE_DAYS`.

---

## ملخص بالعربي

واجهة برمجية (REST API) لنظام حجز المواعيد: الزبون بيشوف الأوقات المتاحة ويحجز، وصاحب العمل بيدير الخدمات وأوقات الدوام والعطل وحالة الحجوزات. النظام بيمنع الحجز المزدوج حتى لو وصل طلبين بنفس اللحظة، والأخطاء بترجع برموز واضحة (`code`)، ومعه توثيق تفاعلي على `/docs` واختبارات آلية و GitHub Actions.
