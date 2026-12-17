# ServerSpan Billing Cycle Switcher

Let the account owner choose a different renewal term on the service details page.
The quote shows the new recurring fee, monthly equivalent and any saving against
an equal period at the current rate. No immediate payment, proration or new invoice.
On approval, the stored cycle and recurring amount change immediately for the next
invoice. The due date and next invoice date must remain unchanged.

## Setup

Target self-hosted WHMCS 8.13+ and 64-bit PHP 8.1+ on a compatible release.
Beta. Verify on a staging copy before production.

1. Copy modules/ into the WHMCS modules/ directory. Activate ServerSpan Billing
   Cycle Switcher under System Settings → Addon Modules. Grant billing staff access.
2. Enter comma-separated product IDs. Blank blocks requests. An asterisk enables
   all products. Start with one ordinary fixed-price product in Review mode.
3. Choose Longer, Shorter or Both. Minimum service age and cooldown default to
   30 days. Cooldown has a one-day minimum. Leave Review enabled until tested.
4. Sign in as a real account owner. Use Change billing cycle on the service
   details page or index.php?m=serverspancycle&service=123 with the service ID.
   The theme must render ClientAreaProductDetailsOutput. The link can also
   appear on restricted products, where the page directs owners to support.
5. Staff review pending requests in Addons → ServerSpan Billing Cycle Switcher.
   Review mode sends an account notification to admins. Decisions trigger a
   general client email. Monitor the activity log for notification failures.

## Operational boundaries

Use only with ordinary catalogue products. Exclude usage-based pricing, custom
billing hooks, bundles and gateway-managed mandates via product selection.
There is no gateway or metering integration. The addon checks the local
subscription ID and common overage flags but cannot detect every external agreement.
No API keys, licence checks or telemetry.

Promotions, group or custom pricing, multiple quantities, configured options,
active addons, pending changes, cancellation requests, open service invoices,
inactive or overdue services and unsupported rates can prevent switching.
Staff approval does not bypass eligibility. Recheck the quote after repricing
or a mode change. Decline stale or failed pending requests before resubmission.
Automatic mode also records a pending request first. If application fails,
verify the service and pending queue before retrying. Avoid approval during
invoice generation. The database transaction cannot undo third-party hook effects.

The admin page lists pending requests and the latest 100 decisions. Deactivation
keeps mod_serverspancycle for history. Resolve pending requests before removal.
Remove the module directory after deactivation. Archive or remove the table
separately according to your retention requirements.

## Verification

Run make test and make package-billing-cycle-switcher from the repository root.
Tests use a simulated Capsule adapter and API. On staging verify:

- Owner versus invited user, unrelated account, and impersonation.
- Each allowed direction, monthly to annual savings, shorter terms and currency.
- Staff approval, decline, duplicate submission, changed rates and open invoices.
- Automatic mode, mail delivery, activity log and unchanged dates.
- Generate a renewal on the test system and verify amount, tax and service period.
