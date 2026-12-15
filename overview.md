# Brick Search Subscriber Points – Retention & Marketing Proposal

## What the idea is

We introduce a new ongoing benefit for every paying Brick Search subscriber: **Brick Points are automatically added to their account simply for remaining subscribed.**

The proposed structure is:

**Monthly subscribers:** 50 Brick Points each month
**Annual subscribers:** 500 Brick Points each year

For monthly subscribers, Madusha would automatically add 50 points **three days before the subscriber's next renewal date**. Annual subscribers would receive 500 points around their annual renewal.

Alongside the points deposit, we create a regular communications programme around Brick Points:

* A push notification whenever subscriber points are added
* A personalised monthly Brick Points statement
* The user's current balance and progress towards their next reward
* Opportunities to earn additional points through shopping and other Brick Search activity
* Future promotions and bonus-point campaigns

This can be implemented using our existing subscription, database and OneSignal infrastructure and **does not require an app update**.

The proposition to the customer is extremely simple:

**Stay subscribed. We add Brick Points to your account every month.**

---

# Why we are doing it

## Turn the subscription into an ongoing relationship

Currently, a subscriber pays £2.99 and gets access to Brick Search's premium functionality.

The problem is that this can become passive. Someone subscribes for the scanner, uses it heavily around a CMF launch and then potentially questions whether they still need the subscription several months later.

Subscriber Points give us something new to build the relationship around.

Every month we can tell the customer:

**"We've just added another 50 Brick Points to your account."**

That changes the monthly interaction from simply taking another £2.99 payment into something positive and visible.

As their balance grows, their relationship with Brick Search also becomes more valuable.

---

## Create a new marketing channel

Potentially the biggest benefit is that Subscriber Points give us a completely new reason to communicate regularly with our paying customers.

Rather than sending another generic promotional email or push notification, we have something genuinely personal to tell them:

**Your points have increased.**

This gives us a recurring monthly marketing cycle:

**Points deposited → push notification → app visit → monthly statement → reward progress → shopping opportunity**

The communications are based on something belonging specifically to that customer, which should make them more relevant than a normal marketing message.

A push saying:

**"50 Brick Points have just landed in your account"**

is fundamentally different from:

**"Check out the latest LEGO sets."**

The first gives the customer a reason to open the app. Once they are there, we have the opportunity to re-engage them with the rest of Brick Search.

---

## Make the monthly statement a marketing product

The monthly Brick Points Statement could become one of our most valuable recurring communications.

Rather than designing it like a newsletter, we should make it feel like an account or bank statement.

For example:

**Your September Brick Points Statement**

Opening balance: 620 points
Subscriber reward: +50 points
Shopping rewards: +130 points
Points spent: 0 points

**Closing balance: 800 points**

**Only 700 points until your next £15 reward**

Below that, we can introduce personalised ways to earn more.

For example:

**Earn more Brick Points**

Shop LEGO through Brick Search and build your balance faster.

This gives us a natural location for LEGO offers, new releases, double-points promotions, Brick Deals activity and other commercial messages.

Instead of asking users to open a marketing email because *we* have something to sell, we're asking them to open an email because **their own account balance has changed**.

---

## Encourage more shopping through Brick Search

The monthly 50 points also introduces more subscribers to the wider Brick Points economy.

Someone with no points balance has little reason to think about earning points.

Someone with 950 points who receives another 50 suddenly has:

**1,000 Brick Points**

and is only:

**500 points / £5 away from a £15 reward.**

That gives us a powerful opportunity to say:

**Want to reach your next reward faster? Earn Brick Points when you shop through Brick Search.**

The points therefore become a bridge between the subscription side of Brick Search and the shopping/affiliate side.

The intended cycle is:

**Subscribe → receive points → check balance → return to Brick Search → shop → earn more points → reach reward → continue subscribing**

This could increase both subscription revenue and affiliate revenue.

---

## Create opportunities for future campaigns

Once subscribers are accustomed to receiving and monitoring Brick Points, we have a much more flexible marketing currency.

We can run campaigns such as:

**Double Points Weekend**

**100 Bonus Points on selected purchases**

**Subscriber-only bonus points**

**500-point annual subscriber reward**

**Complete an action and earn bonus points**

**You're 200 points away from your next reward**

This gives us an incentive that we control ourselves rather than relying entirely on discounts or offers from LEGO and other retailers.

Brick Points effectively become a **first-party marketing currency**.

We can use them to influence behaviour across subscriptions, shopping, engagement and eventually other parts of the Brick Search/Brick Deals ecosystem.

---

## Improve retention

The same mechanism should also help reduce churn.

As subscribers remain with Brick Search, they accumulate value in their account.

A customer with 50 points may not think much about cancelling.

A customer with 1,250 points is much closer to a £15 reward and has considerably more reason to remain engaged.

Because points are forfeited if the account is closed, an accumulated balance creates an additional reason to maintain the relationship with Brick Search.

This doesn't need to eliminate churn to be valuable. Even a relatively small improvement in monthly retention compounds significantly across the subscriber base.

---

# Expected impact on MRR

Brick Search currently generates approximately **£27,700 MRR**.

Using an illustrative starting monthly churn rate of 11%, we can model what relatively modest improvements in retention could mean for the existing subscriber base.

| Scenario     | Monthly churn | Extra MRR after 3 months | Extra MRR after 6 months | Extra MRR after 12 months |
| ------------ | ------------: | -----------------------: | -----------------------: | ------------------------: |
| Conservative |         10.5% |                **+£331** |                **+£471** |                 **+£476** |
| Target       |         10.0% |                **+£666** |                **+£955** |                 **+£982** |
| Strong       |          9.0% |              **+£1,346** |              **+£1,964** |               **+£2,091** |

These figures look only at today's subscriber base and deliberately assume **no additional subscribers are acquired**.

At month 12, that represents an additional annualised recurring revenue run-rate of approximately:

**0.5 percentage-point churn improvement → +£5,700 ARR**

**1 percentage-point churn improvement → +£11,800 ARR**

**2 percentage-point churn improvement → +£25,100 ARR**

In reality, new subscribers would also enter the programme, meaning the benefit should build across successive subscriber cohorts.

The key point is that the programme does not require a dramatic change in behaviour to become meaningful.

A one percentage-point improvement in monthly churn would already be valuable. A two-point improvement would materially increase subscriber lifetime value.

And none of these figures include additional affiliate revenue created if the points programme successfully encourages more subscribers to shop through Brick Search.

---

# Why the economics are attractive

The cost should not be the main reason for launching this programme, but the structure does make the economics attractive.

50 points have a nominal value of 50p, but this isn't equivalent to giving every subscriber 50p in cash each month.

Points accumulate inside Brick Search, require the user to reach the redemption threshold and unused balances are forfeited when an account is closed.

The important comparison is therefore not:

**50p of points versus £2.99 subscription**

It is:

**What additional subscription and affiliate revenue can we generate by using Brick Points as a marketing and retention tool?**

If the programme improves retention, drives more app sessions and generates additional shopping activity, the reward cost becomes a customer marketing investment.

---

# How we implement it

## Step 1 – Automatically add Subscriber Points

Madusha creates an automated process tied to subscription renewal dates.

**Monthly subscriber:** +50 points three days before renewal
**Annual subscriber:** +500 points around annual renewal

Each transaction is recorded as:

**Subscriber Reward**

This lets us identify these points separately from shopping rewards and other promotions.

---

## Step 2 – Trigger the push

As soon as the points are successfully added, OneSignal sends a push notification.

For example:

**50 Brick Points added 🎉**

**Thanks for being a Brick Search subscriber. Another 50 points have just landed in your account.**

The objective isn't simply to inform the customer. It's to create a reason to reopen Brick Search.

---

## Step 3 – Connect the points database to OneSignal

Our own database remains the source of truth.

We extend our existing OneSignal Data Feed so that communications can retrieve each user's points information.

Ideally this includes:

**Opening balance**
**Subscriber points earned**
**Shopping points earned**
**Points redeemed**
**Closing balance**
**Points remaining until next reward**

This allows us to create genuinely personalised communications rather than maintaining the data manually inside OneSignal.

---

## Step 4 – Launch the monthly Brick Points Statement

At the end of each month, every eligible subscriber receives their personalised statement.

The statement should have three clear sections:

**1. Your balance**

How many Brick Points they currently have.

**2. Your activity**

What they earned and spent during the month.

**3. Earn more**

Relevant opportunities to increase their balance.

This third section is where the statement becomes a recurring marketing channel rather than simply an account notification.

---

## Step 5 – Introduce targeted points marketing

Once the basic programme is established, we can segment communications based on points balances.

For example:

**Low balance:** Introduce how Brick Points work.

**Mid balance:** Show ways to earn faster.

**Near redemption:** Emphasise how close they are to the next reward.

**High-value shopper:** Promote relevant points-earning opportunities.

This makes the communications progressively more personalised.

---

## Step 6 – Measure the impact

We should monitor:

**Monthly subscriber churn**
**Renewal rate**
**Churn by points balance**
**Push open rate**
**Statement open/click rate**
**App sessions following points communications**
**Affiliate clicks**
**Affiliate transactions**
**Shopping points earned**
**Reward redemptions**
**Subscriber LTV**

The most important question isn't simply whether customers like receiving 50 points.

It's whether the programme changes behaviour.

Are they opening Brick Search more frequently? Are they shopping through us more often? Are subscribers with growing points balances less likely to leave?

---

# The opportunity

This is ultimately much more than giving subscribers 50 points.

It gives Brick Search a **monthly conversation with every paying customer**.

We deposit something into their account, tell them about it, show them their growing balance and then give them ways to increase that balance further.

That creates a recurring marketing cycle that we currently don't have.

The proposition remains incredibly simple for the customer:

**Stay subscribed. We add Brick Points to your account every month.**

But behind that simple message we're creating a mechanism designed to increase retention, increase app engagement, drive affiliate shopping and make Brick Points a central part of the wider Brick Search ecosystem.

If it reduces churn by even one percentage point, it could create meaningful additional recurring revenue. If it also succeeds in increasing shopping activity, the upside becomes considerably larger.

The 50 monthly points are therefore best viewed not as a subscription discount, but as **a marketing investment that gives us an ongoing reason to bring subscribers back into Brick Search every single month.**
