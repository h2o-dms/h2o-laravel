# Original dashboard parity — 7 October 2026

The main `/app` dashboard now includes the information displayed by the legacy
`/manage/dashboard`. Reference files: `site/themes/cinch.ie/dashboard.php` and
`plugins/dealer/ajax/manage/dashboard.php` in the legacy checkout.

## Information delivered

| Section | Indicators and tables |
| --- | --- |
| Current Stock | Average days, vehicles in stock, awaiting invoice, net stock value, advertised vehicles and all active vehicle categories, including categories with zero vehicles. |
| Sold Stock | Vehicles sold, actual net profit, average days, finance penetration, total finance subsidy, retail average profit and category counts/average profits. |
| Job Cards | Internal/retail reconditioning, labour sales, hours sold, recovery rate, closed/active cards, hours per card, efficiency, productivity and utilisation. Closed pipeline table includes cards, hours, share, labour, parts and reconditioning, with totals. |
| Parts | Total sales, job card/retail/internal/counter sales, sales per card, job card/counter catalogue margins, stock value, depreciated value and accumulated depreciation. |
| Technicians | Workshop, holiday and unavailable hours; net available hours; closed cards; clocked/sold hours; parts per hour; efficiency, utilisation, productivity, lost opportunity and capacity utilisation, with totals and the Parts Only row. |
| Salespeople | Units, total/average profit, average days and finance penetration, with totals. |

The existing operational cards, recent vehicle sales and upcoming workshop remain.
Staff tables include historical activity from inactive users and have no ten-row limit.
New dealer closed categories and imported global categories are both supported.

## Period and calculation rules

- Default period: current calendar month in the dealer display timezone.
- One calendar control selects start/end dates. Presets: today, yesterday, last
  seven/thirty days, this month and last month. Server validation rejects reversed dates.
- Sales and workshop activity use the selected period. Vehicle/parts inventory and
  parts depreciation show the current position, independent of that period.
- Vehicle category calculation flags govern stock valuation, average days, sold
  counts and retail averages independently. Awaiting invoice excludes awaiting approval.
- Vehicle stock value includes purchase net, the four legacy preparation cost
  categories and parts on closed vehicle job cards without a warranty partner.
- Positive-total closed cards supply workshop hours/revenue and pipeline totals.
  All closed cards supply the displayed closed count and parts sales. Retail versus
  internal uses whether a customer is assigned.
- Completed timers belong to cards closed in the selected period, even when clocked
  earlier. Holiday/unavailable descriptions from imported capacity records are retained.
- Parts margin uses weighted current active catalogue prices/costs, as in the legacy
  dashboard. Dealer depreciation thresholds and last purchase dates govern valuation.
- Salesperson finance penetration uses all that salesperson's sold units; the Sold
  Stock penetration denominator uses new/used units, following the legacy rules.

## Rebuild accounting behavior

Actual profit uses the canonical `sale_financials.actual_net_profit`, falling back
to imported sale profit when no snapshot exists. Opening/filtering the dashboard
does not rewrite sales or their invoice snapshots. The legacy dashboard's ad hoc
profit recomputation and fixed 23% VAT assumption are not reinstated.

Counter sales include posted invoices. Credit notes are excluded as in the original
dashboard; quotes/drafts are also excluded so they are not reported as sales revenue.
Labour is classified by the normalized Service Aftersales cost category. Capacity
durations include complete elapsed days/seconds rather than the legacy wrapped hour
component. Ratios safely return zero when there is no denominator.

## Verification

- `DealerDashboardTest`: period defaults/validation, empty states, tenant isolation,
  category flags, immutable financial snapshots, workshop scopes, internal/retail
  parts, margins/depreciation, historical timers/staff, and staff lists beyond ten rows.
- Existing analytics/reporting/automation tests verify Dashboard 2.0 stays independent.
- TypeScript check, production Vite build, PHP lint/Pint and authenticated Inertia
  request to `/app` against the refreshed local MySQL database.
- Read-only comparison against `cinch_legacy`, dealer 11, 1–31 October: stock 215,
  awaiting invoice 13, closed job cards 45 and advertised stock 167, matching the rebuild.
- Private numeric verification report is in ignored
  `storage/app/refresh-20261007/dashboard.json`; no customer/staff data is committed.
