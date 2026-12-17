# ServerSpan Revenue Inspector

Admin-only WHMCS addon for reviewing recurring fees before a price change.
No writes to billing records, hooks, external calls or new tables.

## Install

Target WHMCS 8.13+ and 64-bit PHP 8.1+ on a compatible WHMCS release.
Test on staging first. Copy the contents of modules/ into the WHMCS modules/
directory. Activate ServerSpan Revenue Inspector under System Settings → Addon
Modules. Grant access only to trusted billing staff. Open Addons → ServerSpan
Revenue Inspector. To remove, deactivate and delete the serverspanrevenueinspector folder.

## Reading the report

- Each currency is separate. MRR includes active recurring services and active
  recurring addons at their stored rates across six standard billing cycles.
  It is a monthly equivalent, independent of collections, taxes and credits.
- Product ID exclusions also exclude attached addons. Catalogue comparisons
  skip promotions, configured services, multiple quantities and unavailable
  rates. Addons are checked for zero or negative fees and past due dates only.
- Monthly gap sums positive catalogue shortfalls once per comparable service.
  Above-catalogue fees do not offset it. Large shortfall defaults to 25%.
  Negotiated rates and grandfathered prices may be intentional. A past service
  due date alone does not establish an unpaid invoice.
- Search the table by ID, currency or reason. CSV includes visible findings.
  Keep exports private. Reads use 500-row batches but all findings render on
  one page. Test memory and browser performance on large installations.
- Domain costs, suspended services, invoice reconciliation and automatic
  price updates are outside this beta.

## Verify

Run make test and make package-revenue-inspector at repository root.
On staging check role access, compare a sample against client service records,
test the product exclusion and CSV filter, and verify totals in two currencies.
