# System and dealer navigation icons

## Settings

- Back office > Branding (`/admin/branding`): upload, replace or remove the system icon. Requires the `branding.manage` admin permission, following the existing full-access admin permission rules.
- Manage > Dealer Info (`/app/manage/dealer-info`): Dealer navigation icon card. Uses the existing Dealer Info update permission.
- Recommended file: square 256 × 256 px PNG with transparency. Also accepts JPEG and WebP, at most 2 MB, with each dimension between 64 and 2048 px.
- The system icon is displayed at 40 × 40 px in BrandMark across workspace navigation, back office and login. The current dealer icon is displayed at 36 × 36 px. Images use object-contain to preserve their proportions.
- Removal restores the H2O text mark or the default dealer building icon. The dealer invoice logo has its own existing setting.

## Storage and access

The global path is stored in `options.system_navigation_icon` (option title), and the dealer path in `dealers.invoice.navigation_icon`. No schema change is needed. Files are stored on the local private disk in scoped directories; replacement/removal cleans up managed files. Only the system image is publicly readable, so it can appear on login. Dealer images require the active authenticated dealer context and are also readable by technicians. Changes to the system icon are recorded in the admin audit log.

Shared Inertia props supply versioned image URLs to avoid stale browser images after replacement. Database paths are restricted to managed UUID image filenames and the correct system/dealer directory.

## Verification

- NavigationIconsTest and DealerAndProfileSettingsTest: 15 tests passed, 203 assertions, SQLite in memory.
- TypeScript check, PHP Pint and production build passed.
- Native authenticated HTTP diagnostics returned 200 for both configuration pages. Private asset storage is writable by www-data.
- Coverage includes permissions, technician image access, replacement/removal, unchanged invoice logo, cache URL changes, invalid file dimensions/size/content, and foreign dealer/path isolation.
