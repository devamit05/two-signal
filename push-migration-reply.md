# Reply: Push off OneSignal, phase-wise development plan

Draft. Fill in the [bracketed] items before sending.

---

Thanks for the plan. The phase order, the feature flag with rollback, and the "what each phase must not take on" list are all useful and we're keeping them. Our end state is different, so here is where we are.

## Our direction

- We're removing OneSignal from the app, not just swapping one SDK for another, and we don't plan to keep the OneSignal platform.
- New app versions will use Firebase Cloud Messaging (`firebase_messaging`).
- Twosignal becomes the single place for audiences, push, journeys and email. Email already runs through Resend.

## Corrections from checking the repo

- Twosignal does not have a journey engine yet. The Journeys page only lists the nine OneSignal journeys, read-only. The engine is new work and is our largest item.
- Tags are settled. The Liquid-style token layer reads tags; it doesn't write them. RevenueCat, through Twosignal's webhook path, writes subscription, plan and product tags. The app already sends email and name to RevenueCat as customer attributes. So the OneSignal import becomes a one-off backfill.
- Once OneSignal is off, Twosignal renders all push copy itself, the same way email already does. Non-feed push copy is currently rewritten into OneSignal's Liquid syntax, so this needs changing.
- Scheduled email uses Laravel's delayed mail, which needs a queue worker in production. We're confirming that on our side.

## Decisions made

- **SDK:** Firebase Cloud Messaging.
- **Old app versions:** we will stop OneSignal sends on a set date, [DATE]. Users still on an old version after that date won't receive push. We are sizing that group now.
- **Journeys:** a full engine (multi-step, waits, branches and exits). We'll port in the order in your plan. [Confirm whether "Test Survey" is dropped.]

## Answers to your Phase 0 questions

Numbering follows your plan.

1. **Android coexistence.** No spike needed. The new build removes the OneSignal SDK, so it never runs both SDKs. Old builds keep OneSignal and are reached only through OneSignal. We will test that the new build runs without OneSignal.
2. **Signed-out users.** Agreed. `push_devices.app_user_id` stays nullable. Store the RevenueCat ID on every row, add the Firebase UID when present, and link the row when the user signs in.
3. **Tags.** Answered from the code. Twosignal, fed by RevenueCat, writes subscription, plan and product tags. Email and name come from RevenueCat customer attributes. Currency is set from the customer's country. Points come live from the BrickSearch rewards API. The Liquid tokens read these tags.
4. **Job queue.** Yes, database queue. It is the default in `config/queue.php`, and the `jobs` table exists. Run a supervised `queue:work` in production before the first real send. Scheduled email uses the same worker.
5. **Firebase project and APNs key.** Open. Needs an owner: [OWNER]. We need the Firebase project ID to match the app's config files, and the name of the person who can upload the APNs key.
6. **Brickset onboarding journeys.** Keep the two definitions in the first port, as your plan recommends. Merge them after the engine is proven.
7. **Other OneSignal consumers.** Open. We will list them before decommission. Known so far: the RevenueCat-to-OneSignal integration (to be turned off at cutover), and the app sending `$onesignalUserId` to RevenueCat (stopped at cutover, per your Phase 2 item 7). [Add any others.]

**Rule for the transition:** each user receives each push through one path only. If a device has registered with FCM, send through FCM. Otherwise send through OneSignal. This avoids duplicates, because OneSignal still holds the subscription of a device that has updated.

## Questions for you

1. **Device identity.** The current code uses `onesignal_id` as the join key in several places: personalisation, points deposits and audience lookup. We propose `app_users` as the join key, with `push_devices` linked through the RevenueCat ID and the Firebase UID. Does that work for your design?
2. **Points deposits.** `SubscriberPointsDispatcher` writes the points tag to OneSignal and throws if OneSignal isn't configured. We'd move the balance to `app_users.tags` only, and make the push path depend on the driver rather than OneSignal. Agree?
3. **FCM send model.** HTTP v1 takes one token per message. We read "a chunk of up to 500 tokens" as 500 messages per queued job, not one HTTP call. Agree?
4. **OneSignal-only features.** OneSignal segments and feed-personalised pushes that depend on OneSignal Liquid won't exist under the FCM driver. We propose hiding those options rather than letting them fail silently. Agree?
5. **Analytics.** OneSignal's open and delivery reporting won't carry over. Twosignal will record what the app reports through the events API. Is that acceptable for the first release?

## Open items on our side

- Count of active users on old app versions, and their share of the base.
- Who owns the Firebase project, and who uploads the APNs key.
- Queue worker and scheduler setup in production.
- Other systems that read or write OneSignal (the BrickSearch app, the RevenueCat-to-OneSignal integration, Firebase console campaigns).
- Target cutover date: [DATE].
- Who owns the app build and store review: [NAME].

Happy to talk through any of this. Once you've answered questions 1 to 5, we can agree the Phase 0 answers and start the desk work.



Here the answer of above five question

1. Device identity. Yes. app_users is the person. push_devices is the device, linked by revenuecat_id on every row and by Firebase uid when the user has one. app_user_id stays empty until sign-in, then the row is linked. One person can have several devices. onesignal_id stays only as the OneSignal send key for a device that has not registered with FCM. Personalisation, audiences, and points look up the app_users row, then its push_devices.

2. Points deposits. Yes. The balance is written to app_users.tags and nowhere else. The push uses the transition rule: FCM if that user has a registered device, otherwise OneSignal. A missing OneSignal id must not fail the deposit when an FCM device exists. Today syncBalance() saves the tags and then throws inside the same database transaction, so an OneSignal failure rolls the local balance back. That throw goes away. If the user has neither an FCM device nor an OneSignal id, save the balance, record that the push was not sent, and continue.

3. FCM send model. Yes. One queued job sends up to 500 messages, and each message is its own FCM HTTP v1 call to one token. A bad token disables that device only. The other messages in the job still send.

4. OneSignal-only features. Yes, hide them. Hide onesignal: segments, the OneSignal template id, and OneSignal Liquid on the FCM path so a send cannot fail later. Keep Twosignal local audiences, and keep BrickSearch feed personalisation when the audience resolves to app_users. The desk already renders that from local users. Segments that exist only in OneSignal, such as session count or app version, cannot be sent through FCM. Hide those and list them. Do not leave them in the composer.

5. Analytics. Yes for the first release. Twosignal records accepted, failed, invalid token, and opened when the app calls the events API. FCM does not confirm that the phone displayed the notification. In the Review Requests journey, "received" means FCM accepted the send.
