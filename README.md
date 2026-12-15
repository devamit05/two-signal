# Twosignal — OneSignal push & email dashboard

Laravel app to compose, schedule, and track **push notifications** and **emails** via the OneSignal REST API.

> **Note:** There is no OneSignal MCP server connected in this Cursor workspace. This dashboard talks to OneSignal over HTTPS using `ONESIGNAL_APP_ID` + `ONESIGNAL_REST_API_KEY`.

## Features

- Overview with connected app stats + recent sends
- Compose **push** (all / segment / external user IDs, optional schedule)
- Compose **email** (all / segment / specific addresses, optional schedule)
- Local **send history** with OneSignal delivery details
- Cancel scheduled/queued notifications
- Save reusable **templates**

## User profile model (`app_users`)

Assumes each user has:

| Field | Column |
|------|--------|
| Name | `name` |
| User ID | `user_id` |
| OneSignal ID | `onesignal_id` |
| RevenueCat ID | `revenuecat_id` |
| Collection | `collection` (JSON array) |
| Wishlist | `wishlist` (JSON array) |
| Favourite theme | `favourite_theme` |
| Subscriber? | `is_subscriber` |
| First seen | `first_seen` |
| Last seen | `last_seen` |
| iOS / Android | `platform` (`ios` \| `android`) |

If your production table already exists with these columns, point Laravel `DB_*` at that database. The migration only creates `app_users` when missing.

Target pushes/emails with audience **Filtered app users** (subscriber / platform / theme) or open a user and click **Push**.

## Setup

```bash
cd onesignal-dashboard
cp .env.example .env   # if needed
php artisan key:generate
```

Set in `.env`:

```env
ONESIGNAL_APP_ID=your-app-id
ONESIGNAL_REST_API_KEY=your-rest-api-key
ONESIGNAL_API_URL=https://onesignal.com/api/v1
```

Credentials can be copied from `/Users/timdoel/os/.env` (same BrickSearch OneSignal app).

```bash
php artisan migrate
php artisan serve
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000).

## Routes

| Path | Purpose |
|------|---------|
| `/` | Dashboard overview |
| `/push/create` | Compose push |
| `/email/create` | Compose email |
| `/history` | Local campaign history |
| `/templates` | Saved templates |

## Security note

This MVP has **no login**. Put it behind VPN, basic auth, or Laravel auth before exposing it publicly.
