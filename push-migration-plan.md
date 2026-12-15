# Moving push off OneSignal: plan for review

Status: draft for developer review. Nothing in this plan has been built yet.
Estimates are rough and should be challenged.

## 1. Why, and what "done" means

OneSignal is too expensive for what we use it for. We want to:

- send push notifications ourselves through Firebase Cloud Messaging (FCM), which has no per-device fee;
- define and query audiences ourselves in the desk (Signal Desk / Twosignal), with no OneSignal segments;
- run the existing journeys (automated message sequences) from the desk;
- stop paying for OneSignal.

Cutover is a **hard switch**: on a chosen date the desk sends through FCM and OneSignal sends stop. Devices that have not updated the app by then will not receive push. The date should be chosen from measured adoption (section 9).

### Non-goals

- Replacing Resend for email. It already works and stays.
- A visual journey builder. Journeys are defined in code or JSON.
- Web push. The app is iOS and Android only.
- Rebuilding OneSignal's analytics dashboards.

## 2. Current state

### Numbers (OneSignal app record, read-only)

- 1,309,847 player records in total.
- 98,544 messageable devices. This is the number we have to migrate.

### Flutter app (`tirotim/app`, version 4.4.4)

- Uses `onesignal_flutter` only in `lib/main.dart`: `OneSignal.initialize`, `requestPermission` (deferred until after the promo paywall), `OneSignal.login(<RevenueCat app user id>)`, `User.addEmail`, and passing the OneSignal id to RevenueCat as `$onesignalUserId`.
- Sets no tags, tracks no events, has no click or foreground handlers, and has no in-app message code.
- Already has Firebase: `firebase_core`, `firebase_auth`, `firebase_analytics`, `GoogleService-Info.plist`, `google-services.json`. It does **not** have `firebase_messaging`.
- Deep links go through `app_links` and `MainRouteGenerator` (`bricksearchapp://` scheme and universal links).
- iOS has `OneSignalNotificationServiceExtension` (pinned to `OneSignalXCFramework` 5.2.14) for rich push images.

### Desk (`signal-desk`, Laravel 12)

Already in place and reusable:

- RevenueCat webhooks and subscription history (`RevenueCatWebhookController`, `SubscriptionHistoryService`), handling `INITIAL_PURCHASE`, `RENEWAL`, `CANCELLATION`, `UNCANCELLATION`, `EXPIRATION`, `BILLING_ISSUE` and others.
- Local audiences and filtering (`LocalAudience`, `LocalAudienceMapper`, `PreviewAudienceUsers`, `MessageAudience`).
- Per-user Liquid personalisation (`MessagePersonalizer`, `LiquidPreview`).
- Email through Resend, message templates (`MessageTemplate`), and campaign history (`NotificationCampaign`).
- A scheduler with per-minute commands (see `routes/console.php`).

OneSignal touchpoints that must be replaced or removed:

- `OneSignalService` (create and cancel notifications, journeys, segments, users) and `OneSignalSegmentCatalog` / `OneSignalSegmentProvisioner`.
- Push sends in `PushController` and `SubscriberPointsDispatcher::sendDepositPush` (daily points deposit push).
- Audience resolution and previews that read OneSignal data: `AudiencePreviewController`, `UserSearchController`, `SegmentController`, `IndividualAudience`, `OneSignalNamedUsers`, `ChannelReadiness` (push readiness).
- Sync jobs: `onesignal:mirror-subscriptions` (hourly), `SyncAppUsersFromOneSignal`, `AppUserOneSignalSync` (tags, names, and plan data pulled into `app_users.tags`).
- UI that reads OneSignal: `JourneyController` and the journeys page, `HistoryController`, `DashboardController`, `ManagementController`, `ComposerAssistant`.
- `.env` / `config/onesignal.php`.

Operational constraints:

- `QUEUE_CONNECTION=sync` today. Broadcasts to about 100,000 devices need a real queue and worker.
- The local database used in development holds almost no users, so reach and adoption cannot be measured locally.

### Journeys (read-only inventory from the OneSignal API)

21 journeys exist, 9 are active.

| Journey | Trigger | Steps | Needs |
|---|---|---|---|
| Trialist | event `rc_subscription_started` (trial products) | tag, push, email, wait 6d, push, wait 1d, push, email | linear |
| Billing error | event `rc_subscription_billingerror` | email | linear |
| New subscriber push and email pre-app open | segment entry (new additions only) | push, wait 5m, email | linear |
| Brickset Onboarding (iOS) | event `rc_subscription_started` (Brickset trial product) | push, email, in-app message, wait 30d | linear, in-app message |
| Brickset Onboarding (Android) | same as iOS | same as iOS | linear, in-app message |
| Review Requests | segment entry (new additions only) | in-app message, email, tag, wait 5m, if the earlier send was received do nothing, else push | in-app message, "received" branch |
| Renew Prompt - Cancellation | segment entry, re-entry after 30d, early exit on segment | if in segment do nothing, else in-app message; wait about 26d; if in segment email, else the same email | segment branch, early exit, re-entry, in-app message |
| Expired - Segment | segment entry, re-entry after 30d, early exit on segment | tags, if in segment push A else push B, email, wait 1d, push, wait 3d, then "clicked" branches that set `expired` / `reengaged` tags or send another push, final email | segment branch, early exit, re-entry, "clicked" branch, tags |
| Test Survey | segment entry | in-app message, wait until clicked | looks like a test; propose dropping |

Observations that drive the design:

- Triggers are either RevenueCat subscription events or segment entry. The desk already receives the RevenueCat webhooks.
- Branch conditions are either segment membership (easy locally) or "notification clicked / received" (needs the app to report back).
- Tags are used as journey state (`review_requested`, `subscription_type`, `onboarded`, `status`, `expired`, `reengaged`).
- Step types in use: `send_push`, `send_email`, `send_iam` (in-app message), `wait`, `tag`, `yes_no`, `wait_until`.

## 3. Target architecture

```
RevenueCat webhook --> desk (SubscriptionHistoryService) --> journey events
                                                              |
Flutter app --register token / report opened--> desk API      v
                                                    journey engine (scheduler, every minute)
Desk composer / points dispatcher / journeys --> push sender (queue) --> FCM HTTP v1 --> APNs / Android
                                             \-> email via Resend
```

## 4. Workstreams

### A. Data model (new tables)

- `push_devices`: id, `app_user_id` (nullable until linked), `revenuecat_id`, `firebase_uid` (nullable), `platform`, `token` (unique, indexed), `app_version`, `locale`, `permission_status`, `last_seen_at`, `disabled_at`, `disabled_reason`.
- `push_deliveries`: id, `notification_campaign_id` (or journey run id), `push_device_id`, `status` (accepted, failed, invalid_token), `fcm_message_id`, `error_code`, `sent_at`, `received_at` (nullable), `clicked_at` (nullable).
- `journeys`: id, key, name, state, `trigger` (JSON), `audience` (JSON), `steps` (JSON), `early_exit` (JSON), `reentry_seconds`.
- `journey_enrollments`: id, `journey_id`, `app_user_id`, state, `current_step`, `next_run_at`, `entered_at`, `completed_at`, `exit_reason`, unique key to prevent duplicates inside the re-entry window.
- `user_tags` (or reuse `app_users.tags`): journey state tags such as `status=newly_expired`. Decide the source of truth (open question 3).

### B. App-facing API (desk)

- `POST /api/push/devices`: register or refresh a token. Body: token, platform, app version, locale, permission status.
- `DELETE /api/push/devices`: unregister on sign-out.
- `POST /api/push/events`: report `opened` (and optionally `received`) with the desk message id that was put in the notification `data`.
- Auth: verify the Firebase ID token (`kreait/laravel-firebase`, or verify the JWT directly). Needs a decision for signed-out users that only have a RevenueCat anonymous id (open question 2).
- Rate limit all three. Never log full tokens. Treat tokens as personal data.

### C. FCM sender (desk)

- FCM HTTP v1 with a Google service account (store the JSON outside the repo, reference by path in config).
- Send in chunks of up to 500 tokens, as a queued job per chunk. Retry with backoff on 429 and 5xx. Respect the 4 KB payload limit.
- Mark tokens inactive on `UNREGISTERED`, `INVALID_ARGUMENT`, and `SENDER_ID_MISMATCH`.
- Payload: title, body, optional image, launch URL in `data`, our message id in `data`, collapse key, TTL, priority. iOS needs `mutable-content` for images.
- Personalisation: render Liquid per device owner through `MessagePersonalizer`; non-personalised broadcasts can share one payload.
- Scheduling: `send_after` becomes a delayed job.
- Replace `OneSignalService::buildAudiencePush` / `createNotification` and update `PushController`, `SubscriberPointsDispatcher::sendDepositPush`, and the composer.
- Production needs a real queue (database or Redis) and a supervised worker.

### D. Segments and audiences (desk)

- Remove OneSignal segments from the push flow. Push audiences use the same local audience logic email already uses, resolved to `push_devices`.
- Recreate the segments the nine journeys depend on as local definitions. Their definitions live in OneSignal today and must be exported first.
- Replace `ChannelReadiness` push checks with "has an active `push_devices` row".
- Remove or retire: `OneSignalSegmentCatalog`, `OneSignalSegmentProvisioner`, `OneSignalNamedUsers`, `onesignal:mirror-subscriptions`, `SyncAppUsersFromOneSignal`, `AppUserOneSignalSync` (after the tag sources are replaced).

### E. Journey engine (desk)

- Step types: `send_push`, `send_email` (Resend), `wait`, `set_tag`, `if` (condition: `in_segment`, `push_clicked`, `push_received`), `end`.
- Triggers: a subscription event (name plus attribute filters, for example product id and period type) or segment entry.
- Rules: early exit on segment membership, re-entry cooldown, uniqueness per user inside the cooldown.
- Execution: a scheduled command every minute selects due enrollments, runs steps until the next wait, and is idempotent so a crash does not double-send.
- Event source: emit journey events from `SubscriptionHistoryService` webhook handling, mapping to the names above.
- Port the nine active journeys (appendix) as seed definitions, with tests per journey.
- Replace `JourneyController` / the journeys page with a page for our own journeys and enrollments.

### F. Content

- Export the push and email templates used by the active journeys from OneSignal and recreate them as `MessageTemplate` rows. Keep Liquid tags compatible.
- Email templates reuse the desk's existing email layout.

### G. Flutter app (separate repo, `tirotim/app`)

- Add `firebase_messaging`. Remove `onesignal_flutter` and the iOS `OneSignalNotificationServiceExtension` target and Podfile entries.
- Keep the current permission timing (after the promo paywall completer).
- Get the FCM token after identity is ready and register it with the desk. Re-register on token refresh and when the user changes. Unregister on sign-out.
- Notification handling: foreground presentation (iOS presentation options, Android notification channel plus local notifications), tap handling that routes the `url` through the existing `MainRouteGenerator`, and a call to the desk `opened` endpoint.
- iOS: upload the APNs auth key to the Firebase project, keep push and background modes in entitlements, and add a Firebase-compatible notification service extension for images.
- Android: `POST_NOTIFICATIONS` runtime permission on Android 13 and above, and a default notification channel.
- Remove the `$onesignalUserId` RevenueCat attribute and the RevenueCat to OneSignal integration once cut over.
- In-app messages: add `firebase_in_app_messaging`. Campaigns are configured in the Firebase console and targeted by an audience or user property, not sent to a single user at an exact moment. The desk sets the flag and the message shows on the next app open.

### H. Cutover and decommission

- Add an adoption view to the desk: registered devices, active in the last 7 and 30 days, by platform and app version, compared with the 98.5K OneSignal figure.
- Cutover: switch the desk push path to FCM, stop OneSignal sends, disable the OneSignal cron jobs, archive journeys in OneSignal, turn off the RevenueCat to OneSignal integration, remove `config/onesignal.php` usage, and cancel the subscription.
- Keep a documented rollback for the first days: the OneSignal code path stays behind a config flag until the plan is signed off as complete.

## 5. Phasing and rough estimates

| Phase | Work | Rough effort |
|---|---|---|
| 0. Spikes | See section 6 | 2 to 4 days |
| 1. Desk foundation | Tables, token API, FCM sender, queue, local push audiences, history | 1 to 2 weeks |
| 2. App build | Workstream G, test on real iOS and Android devices, store review | 3 to 5 days dev, plus review |
| 3. Journey engine | Workstream E and F, port nine journeys | 1 to 2 weeks |
| 4. Adoption and cutover | Watch adoption, pick the date, cut over, decommission | depends on app updates (weeks) |

Phases 1 and 2 can run in parallel. App update adoption is the long pole, not development.

## 6. Spikes to run first

1. **Can OneSignal and `firebase_messaging` coexist in one Android build?** Both register a messaging service. If they conflict, the plan has to be a single build that swaps the SDKs, and the only adoption signal before cutover is the new build's version share, not registered tokens. This affects the whole rollout order.
2. **Rich push images on iOS** with the replacement notification service extension.
3. **Token identity**: confirm what identifier links a device to `app_users` (RevenueCat id, Firebase uid, or both) and how signed-out users behave.
4. **Where do OneSignal tags such as `bs_email`, `bs_name`, plan and currency tags come from today?** The desk reads them back from OneSignal. If the BrickSearch backend writes them, that writer has to move to the desk or the database.
5. **Segment export**: list the OneSignal segments referenced by the nine journeys with their filter definitions.

## 7. Risks

| Risk | Mitigation |
|---|---|
| Devices that have not updated are silent after cutover | Ship the app early, track adoption weekly, choose the date from data, consider in-app update prompts |
| Receipts: FCM cannot confirm delivery in real time | The "received" branch in Review Requests becomes "send accepted"; accept the difference |
| Click tracking depends on the app reporting taps | Include `opened` reporting in the first app build |
| In-app messages are not per-user-timed | Use flag plus console campaign; or replace those steps with push or email |
| Tag source disappears with OneSignal sync | Spike 4 before any build starts |
| Large broadcasts block the web request | Real queue and worker in production before first send |
| Notification permission lost for users who reinstall | Cannot be fixed; measure and message sensibly |
| Email volume grows if journeys move fully to Resend | Check the Resend plan limits |

## 8. Testing and acceptance

- Unit and feature tests for: token register/unregister, invalid-token cleanup, chunked sends, personalisation, local push audiences, and each journey definition (trigger, waits, branches, early exit, re-entry, idempotency).
- Manual end-to-end on at least one real iPhone and one real Android phone: permission prompt after the paywall, token appears in the desk, one-off push with image, tap opens the right screen, journey step fires on time.
- A staging run that sends to internal devices only before any customer send.
- Acceptance for cutover: adoption threshold agreed, a successful points deposit push and one journey run end to end on production, rollback flag verified.

## 9. Cutover criteria (to agree)

- Percentage of the 98.5K messageable devices that have registered an FCM token (target to agree, for example 80 percent of devices active in the last 30 days).
- At least one full week of clean sends to internal devices and a small percentage of real users.
- All nine journeys either ported and verified, or explicitly dropped.

## 10. Open questions for the developer

1. Can OneSignal and `firebase_messaging` run in the same Android build (spike 1)?
2. How should signed-out and RevenueCat-anonymous users register tokens?
3. What is the source of truth for tags used by segments and journeys (`app_users.tags`, a new table, RevenueCat)?
4. Job queue choice for production (database or Redis) and who runs the worker.
5. Is the Firebase project used by the app the same one OneSignal's `fcm_sender_id` points at, and who holds the APNs key today?
6. Should the two Brickset Onboarding journeys become a single journey with a platform check?
7. Are there other consumers of OneSignal outside this repo, such as the BrickSearch backend writing tags or sending its own pushes?

## Appendix: files most likely to change

Desk: `app/Services/OneSignalService.php`, `app/Services/SubscriberPointsDispatcher.php`, `app/Http/Controllers/PushController.php`, `JourneyController.php`, `HistoryController.php`, `DashboardController.php`, `ManagementController.php`, `AudiencePreviewController.php`, `UserSearchController.php`, `SegmentController.php`, `app/Support/ChannelReadiness.php`, `MessageAudience.php`, `IndividualAudience.php`, `PreviewAudienceUsers.php`, `OneSignal*` support and service classes, `app/Services/SubscriptionHistoryService.php`, `routes/web.php`, `routes/api.php`, `routes/console.php`, `config/onesignal.php`.

App: `pubspec.yaml`, `lib/main.dart`, `lib/routes/main_route_generator.dart`, `ios/Podfile`, `ios/Runner/Runner.entitlements`, `ios/OneSignalNotificationServiceExtension/*`, `android/app/src/main/AndroidManifest.xml`, `android/app/build.gradle`.
