---
title: "API Tokens"
topic: account.api-tokens
version: 2
keywords:
    - API key
    - access token
    - personal access token
    - bearer token
    - REST API
    - create token
    - revoke token
    - API access
    - integration key
audience: []
related:
    - account.profile
    - account.two-factor
---

API tokens let external programs access the WorkDiary interface on your
behalf without using your password. When creating one you assign a name
that helps you later associate the token with a purpose or device.

The actual token value is shown only once, directly after creation.
Copy it immediately and store it securely, because it cannot be viewed
again afterwards. In the overview you only see the name and creation
time of your existing tokens.

Important: an API token is a full access key to your account. Never
share it and transfer it only over secure channels. If you suspect
misuse or no longer need a token, revoke it immediately; a revoked
token can no longer be used right away.

**Querying periods:** If you filter by a period through the interface, the days
count in Coordinated Universal Time (UTC), not in the time zone of your
organisation. This concerns orders, on-call shifts, emergency assignments,
purchase orders and protocols. An order at 00:30 in Berlin belongs to the previous
day there. So query one day more and check the time. Plain date fields such as the
invoice date have no time zone.
