# Cursor implementation handoff

Use this brief when the owner authorizes the build. The current pack is for discussion and estimation.

> Implement VAYURO using PHP, MySQL and Razorpay Standard Checkout. Read 01 through 08 in order. Use the approved entries in the owner decision sheet. Keep unselected commercial settings configurable; label demo prices and rates. Keep shared Amazon inventory and external integrations behind their own agreed scope.
>
> First inspect the repository, host constraints and existing conventions. Map each PRD requirement to a route, database entity and acceptance test. Pick a compatible supported PHP runtime, parameterized database access, versioned migrations and a public-only document root. Keep secrets outside tracked source.
>
> Build in vertical slices. First deliver a mobile catalogue, SKU stock, guest cart and server-calculated order. Next integrate Razorpay Test Mode, webhook validation, idempotent confirmation and payment recovery. Then implement owner-only creator provisioning, invite activation, product links, coupon attribution and isolated creator views. Finish fulfilment, partial returns, earnings release, payout reservation and admin reconciliation.
>
> Seed only labelled demo users and the five known catalogue families. Generate demo credentials locally. Preserve original order snapshots and payout history. Run tests from 07, including concurrency, partial returns, duplicate notifications and creator isolation. Record each result and any unverified external dependency.
>
> Deliver runnable source, migration/seed commands, a configuration example with placeholders, job schedule, deployment steps and a test report. Keep live payments and external communications disabled until the seller supplies the appropriate production settings and authorizes launch.
