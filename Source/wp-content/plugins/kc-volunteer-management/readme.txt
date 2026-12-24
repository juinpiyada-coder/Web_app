* Fixed repeated Panchayat Filter options by grouping normalized Panchayat names and applying the selection to all matching Panchayat records and their descendants.
= 1.5.9-alpha.48 =
* Increased mobile bottom-navigation icon size and added a Logout icon for Admin, Volunteer and Team Member dashboards; the Logout item replaces Settings in Admin navigation.
* Restored the website/theme header and its navigation on mobile dashboard pages instead of hiding it.
* Fixed Panchayat filtering by resolving all descendant location IDs, including deeper Village hierarchy levels; Village filter options now associate with their nearest Panchayat ancestor.
* Reworked Location Overview — Sharkaghat into a side-by-side constituency map and Tehsil/Panchayat/Village totals. Panchayat and Village totals now use the same deduplicated report result sets so the displayed totals match their respective report tables.
* PHP syntax validation passed. Live WordPress database and real-device testing are still required.

= 1.5.9-alpha.46 =
* Restored and hardened mobile hamburger open/close behavior across Admin, Volunteer and Team Member dashboards, including close-on-navigation, outside-content click and Escape-key handling.
* Village-wise reports now group entries by normalized Village name so the same Village name is listed once; Panchayat-wise report query remains unchanged from alpha.43.
* Expanded the Admin Dashboard to include live-data Recent Activity, Users by Role, Pending Approvals, Team Performance and Latest Registrations sections, alongside Statistics Cards and Quick Actions.
* Updated the Admin Dashboard panels for desktop, tablet and mobile responsive layouts to follow the supplied SKT Vikas dashboard reference.
* Removed the Action column from Volunteer and Team Member tables in Detailed Reports; all other columns and their data are retained.
* PHP syntax validation passed. Live WordPress/database and real-device responsive testing are still required.

= 1.5.9-alpha.43 =
* Restored mobile hamburger navigation in Admin, Volunteer and Team Member portals with accessible expanded state, close-on-navigation and Escape-key support.
* Updated Reports dashboard chart panel layout to a 35:35:30 desktop column ratio, with tablet and mobile stacking.
* De-duplicated Panchayat report rows by normalized Panchayat name and normalized hierarchy labels used in Sarkaghat location overview counts.
* Detailed report View links open in a new tab; Team Member View opens the corresponding WordPress user profile.
* Refined Admin Dashboard responsive styling to better match the supplied SKT Vikas dashboard reference while retaining live database values.

= 1.5.9-alpha.38 =
* Added protected Location create, edit, delete and duplicate-merge workflows. Delete blocks linked records and children; merge remaps volunteer, team member and activity references transactionally.
* Detailed Team Member reports show saved voting-member names from registration family_members data.
* Village reports include total Volunteers + Team Members + Voting Members.
* Responsive report typography and single-column pie labels updated.

= 1.5.9-alpha.34 =
* Aligned Reports title and date/status filters on one desktop row, with a responsive stacked layout on small screens.
* Updated Activity Performance to a four-series status trend: Completed, In Progress, Pending and Rejected; Status Distribution now uses the same four labels. Approved activities are grouped with Completed.
* Updated Panchayat-wise and Village-wise reports to show Volunteers, Team Members and an Active Participation Rate percentage.
* Updated Detailed Reports columns with S.No, Name, Mobile No., Panchayat, Village, Status, Last Activity and Action.
* Expanded review comments to full width and placed separate Approve, Reject and Request Changes buttons below the comment field.
* Applied the Admin dashboard visual theme to Volunteer and Team Member portal shells.
* Improved Sarkaghat location root lookup to recognize common Assembly Constituency type aliases and a name-based fallback. Counts still depend on the configured location hierarchy in the site's database.

= 1.5.9-alpha.30 =
* Added separate Activity Approvals and Inquiry Approvals screens to the Volunteer Dashboard, each with its own pending count and review cards.
* Added visible approval shortcut cards to the Volunteer Dashboard home and pending-count badges in the sidebar.
* Kept the combined Team Approvals route as a compatibility link; volunteer reviews remain limited to submissions assigned to that volunteer.

= 1.5.9-alpha.29 =
* Replaced role-specific login tabs/forms with one shared login panel; authenticated users are routed automatically by account role.
* Converted Admin Team Member Inquiries from table rows into a social-style post feed in both the front-end Admin Dashboard and wp-admin inquiry screen.
* Preserved inquiry conversation/reply controls within each feed post.

=== KC Volunteer Management ===
Stable tag: 1.5.9-alpha.38
Requires at least: 6.2
Requires PHP: 7.4

Development build — do not install on the live site without staging tests.

= 1.5.9-alpha.24 =
* Critical fix: exclude admin-post.php form-processing requests from front-end role redirect so authenticated Volunteer and Team Member Inquiry, Activity and Profile submissions reach their registered handlers.
* Rebased on the supplied v1.5.9-alpha.20 Activity Review Cards package.
* Hardened Team Member Activity Submission: validates the logged-in Team Member role, resolves the member and owning Volunteer from the database, handles nullable team_member_id safely, verifies the saved activity, and logs database/media errors.
* Sends Team Member submission results back to the Team Member Portal and provides clear submission/membership notices.
* Added Reposting as an internal Admin Portal section and Admin Dashboard quick action; Admin sidebar now links to the internal section rather than the standalone /reposting/ URL.
* Improved Inquiry submission with role and linked-owner validation, accepted member-status handling, database persistence verification, and error logging.
* Improved Volunteer and Team Member profile updates, including safer JPG/PNG/WEBP validation, profile photo cache-busting, explicit redirects, and database error logging.
* Updated accepted Team Member status handling for profile, inquiry, activity and dashboard lookups.
* Unified plugin button styling, hover states, disabled states and mobile sizing.

* Added front-end Volunteer and Team Member profile editing, including profile photo uploads. Mobile numbers remain read-only and are not updated by the handlers. Team Member profile image values are saved consistently to the member record and user meta; legacy image recovery now requires an exact email match.

= 1.5.9-alpha.15 =
* Form #3 Volunteer Registration now reads the configured Fluent Forms chained_select hierarchy (Assembly constituency, Tehsil, Panchayat, Village) and stores the selected hierarchy in user meta.
* Form #3 and Form #4 consent validation now accepts Fluent Forms checkbox values represented as scalar, array, or JSON data while rejecting explicit false values.
* Mobile duplicate checks are limited to known phone meta keys and compare normalized phone numbers, including common +91 / last-ten-digit formatting.
* Volunteer approval now checks database writes, safely reuses existing volunteer profiles and teams, verifies the saved status, and avoids duplicate profile/team creation on retries.
* Team Member approval now verifies the status update before changing the WordPress account role.
* Added an Admin → Volunteers → Team Member Inquiries screen so inquiry records can be reviewed from wp-admin.
* Logged-in portal dashboard pages send no-cache headers to reduce stale summary cards and approval states caused by page caching.
* Preserves existing dashboard styling, report layout, Sarkaghat GeoJSON asset, social activity features, and 8–15 character password validation from alpha.13.
* Static PHP syntax and ZIP integrity checks passed; staging WordPress workflow tests are still required before production use.


Day 1 / Step 2 changes:
- Portal login now accepts mobile number, legacy username, or registered email.
- Existing accounts with kc_mobile_number user meta can authenticate using that mobile number without changing their WordPress username.
- New mobile-number usernames continue to work.
- Role-specific Admin, Volunteer, and Team Member checks remain in place.
- Password reset identifier resolution supports mobile, username, and email. Email reset is sent only when a valid email is registered; accounts without email require administrator-assisted recovery because no SMS gateway is configured.
- Login labels and invalid-login message updated.

Important:
- Fluent Forms Form #3 and Form #4 still need their Email fields marked Optional in Fluent Forms settings if they are currently configured as Required. This plugin build does not silently rewrite the saved form definitions.
- This is not live-site tested. Test on a staging copy first and back up the database/files.


Phase 1 / Social Activity Feed integration (alpha.4):
- Added activity like/unlike records with one like per user per activity.
- Added comments and reply records for activities.
- Added category filters and Admin-only activity status filters in the feed.
- Added Team Only / Request Public Visibility selection during activity submission. Public posts remain hidden until approved; only approved public posts are shown to logged-out visitors.
- Added database tables for likes and comments; existing activity records default to Team Only visibility.
- This build has passed PHP syntax and ZIP integrity checks only. WordPress database migration, role-permission, AJAX/form workflow, and live front-end tests are still required on staging before production use.


= 1.5.9-alpha.6 =
* Added approved-public activity reposting with per-user repost toggle and counts.
* Rebuilt My Activities as a responsive activity-card feed with review notes, media, likes and comments.
* Added [kc_reposting] shortcode for the Reposting Page.
* Improved login tab accessibility and mobile layout.
* Added non-destructive activity_reposts table migration.

= 1.5.9-alpha.7 =
* Expanded front-end Reports Dashboard with date and activity-status filters.
* Added searchable detailed report tabs for Volunteers, Team Members, Activities, Panchayats and Villages.
* Added current-table CSV export and browser Print / Save as PDF support.
* Added responsive report controls and print stylesheet.
* Existing My Activities shortcode and existing database records are retained.


Sarkaghat GeoJSON map
---------------------
The Reports Dashboard includes a GeoJSON boundary for Sarkaghat Assembly Constituency (AC No. 35), Mandi, Himachal Pradesh. Source: DataMeet Community Created Maps of India, converted from India_AC Shapefile (WGS84 / EPSG:4326). Boundary data may contain inaccuracies and is not an official legal demarcation. Map tiles are provided by OpenStreetMap contributors. Leaflet 1.9.4 is loaded from unpkg CDN.


Map loader fix (1.5.9-alpha.11):
- Added Leaflet CDN fallback loading so the Sarkaghat map does not silently remain blank when the primary CDN is unavailable.
- Added explicit loading/error states and GeoJSON response validation.
- Added jsDelivr Leaflet stylesheet fallback.
- PHP syntax and emitted JavaScript syntax checks passed; live WordPress rendering still requires verification.


Day 1 / Form integration update (1.5.9-alpha.12):
- Team Member registration now reads Fluent Forms chained_select address data.
- Voting-member count and repeater family names are stored in team member records and user meta.
- Added team_members columns for voting_members and family_members (dbDelta upgrade).
- Form #3 and Form #4 export updates require First Name and Terms consent to match plugin validation; email remains optional.
- Form #4 repeater JavaScript limit now matches the configured maximum of 10.


= 1.5.9-alpha.16 =
* Added verified database persistence checks and error logging for Activity and Inquiry submissions.
* Added a dedicated Team Member Inquiries section to the front-end Admin Dashboard.
* Improved Volunteer and Team Member activity/inquiry history queries to include linked records.
* Improved historical inquiry thread access and Admin Activity submitter attribution.

= 1.5.9-alpha.18 =
* Fixed administrator login redirect: /wp-admin/ logins return to the WordPress backend.
* Standard portal Admin Login continues to redirect to the front-end Admin Dashboard.


= 1.5.9-alpha.40 =
* Reports header now places report filters and download action on the right of the left-aligned title.
* Replaced From date, To date, Apply and Reset controls with Date, Panchayat and Village filters.
* Status distribution labels display in one vertical column on desktop and beside the pie chart on mobile.
* Moved the Detailed Reports search field below its heading.
* Stacked Panchayat-wise and Village-wise report tables in one column.
* Combined duplicate village-name rows within the same parent Panchayat and corrected voting-member aggregation.
* Replaced the CDN-dependent Leaflet loading state with a locally rendered SVG from the bundled AC-35 GeoJSON boundary.
* Location Overview counts now traverse all descendant levels under matching Sarkaghat/Sharkaghat assembly location records.
* Existing database schema and user relationships are unchanged by this reports-only update.
* PHP syntax and ZIP integrity checks passed. Live WordPress/database and responsive browser testing remain required.


= 1.5.9-alpha.41 =
* Refreshed Admin Dashboard KPI cards and responsive layouts.
* Added admin Team Member reassignment and unassignment controls.
* Added Plugin Appearance Settings for font family, typography sizes and UI colors.

= 1.5.9-alpha.42 =
* Removed the mobile hamburger menu from the admin portal header; retained the fixed mobile quick-navigation bar.
* Applied consistent orange active-menu styling to Volunteer and Team Member dashboards, including hover/focus consistency.
