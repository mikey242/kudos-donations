=== Kudos Donations - Donation Forms for Mollie & Stripe ===
Contributors: iseardmedia
Tags: donation, fundraising, recurring donations, mollie, stripe
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 4.4.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Donation buttons and forms for Mollie and Stripe. One-off and recurring donations, PDF receipts, and no platform fees on your donations.

== Description ==

= Accept donations without platform fees =

*Kudos Donations* adds donation buttons and forms to your WordPress site, for charities, foundations, clubs, churches and personal causes. Donations go straight to your own Mollie or Stripe account. Many free donation plugins add their own percentage to every donation; Kudos Donations never does, so you only pay your payment provider's transaction fee.

Donors pay with the methods they know: iDEAL, Bancontact, SEPA Direct Debit, PayPal and cards through Mollie, or cards, Apple Pay, Google Pay and local payment methods through Stripe. A guided setup gets you from installing the plugin to your first donation in minutes.

= Key Features =

* No Platform Fees: Kudos Donations takes nothing from your donations. You only pay your payment provider's own transaction fee.
* Mollie & Stripe Integration: Accept payments via credit card, PayPal, iDEAL, SEPA Direct Debit and more, using the Mollie or Stripe payment gateway.
* Guided Setup: A step-by-step onboarding flow walks you through connecting your payment provider and going live.
* Button or Embedded Form: Show a donate button that opens the form in a pop-up, or embed the form directly in any page. Place it with the block or a shortcode.
* Campaign Management: Set up and manage multiple donation campaigns with flexible options, including one-off and subscription-based donations.
* Customizable Donation Forms: Personalize the look of your donation forms by adjusting colors, text, and even applying custom CSS for each campaign.
* Campaign Goals & Progress Tracking: Set campaign-specific fundraising goals and show progress bars to your visitors.
* Multi-Currency Support: Accept donations in multiple currencies for a global reach.
* Comprehensive Donor Management: Access detailed insights into donors, transactions, and subscriptions.
* Automated Donation Receipts: Automatically generate and send donation receipts via email, complete with PDF attachments.
* PDF Donation Summaries: Generate downloadable PDFs for every successful donation, providing donors with clear and professional records.

= Source =
The Git repository for this plugin can be found [here](https://code.iseard.media/michael/kudos-donations).

== Installation ==

You will need a [Mollie](https://www.mollie.com/) or [Stripe](https://stripe.com/) account to accept donations.

1. Install using the WordPress plugin control panel or manually download the plugin and upload the *kudos-donations* folder to the /wp-content/plugins/ directory
1. Activate the plugin through the *Plugins* menu in WordPress.
1. Go to the *Donations* menu in the dashboard and follow the setup steps to choose your payment provider, add your API key and go live.

== Frequently Asked Questions ==

= Is Kudos Donations free? =

Yes, Kudos Donations is a free open-source plugin.

= Does Kudos Donations take a commission from my donations? =

No. Kudos Donations adds no platform fee to your donations: they go straight to your own Mollie or Stripe account, and you only pay your payment provider's transaction fee.

= Which payment providers are supported? =

Kudos Donations works with Mollie and Stripe. You can choose your provider under *Donations > Settings > Payment* and switch at any time. Donations and subscriptions made with a previous provider continue to be processed, as long as its API key stays configured.

= Which payment methods are supported? =

This depends on your payment provider and the methods enabled on your account. Mollie supports a wide range of payment methods such as iDEAL, credit card and PayPal, see [Mollie's payment methods](https://www.mollie.com/en/payments). Stripe supports cards, wallets such as Apple Pay and Google Pay, and many local payment methods, see [Stripe's payment methods](https://stripe.com/payments/payment-methods).

= How can I use recurring payments? =

With Mollie, recurring payments require either SEPA Direct Debit OR credit card payment methods to be enabled on your account. For more information visit [this link](https://help.mollie.com/hc/articles/214558045-What-are-the-conditions-for-the-use-of-Recurring-).

With Stripe, recurring payments are available on all accounts.

= I've enabled the required recurring payment methods, but I still cannot use recurring. =

If you changed your Mollie account after adding it to Kudos Donations, you will need to refresh the payment methods. To do this, go to *Donations > Settings > Payment* and click the "Refresh Payment Methods" button.

= Do I need to set up a webhook for Stripe? =

Normally not. Kudos Donations registers a webhook with Stripe automatically when you save your API key. If your key does not have permission to do so (for example a restricted key), you will see a notice explaining how to add the webhook in your Stripe Dashboard and paste its signing secret into the Stripe settings.

= How much does it cost? =

Kudos Donations is free. Mollie and Stripe registration is free, and you only pay a small fee per transaction. See [Mollie pricing](https://www.mollie.com/pricing) and [Stripe pricing](https://stripe.com/pricing) for details.

= Can anyone use Mollie or Stripe? =

Mollie is available to anyone with a registered company. Stripe is also available to individuals and sole traders in supported countries.

= Can I use Kudos Donations in my country? =

You can use this plugin in any country that is supported by your payment provider. See the lists of countries supported by [Mollie](https://help.mollie.com/hc/articles/115002116105-Can-I-use-Mollies-services-in-my-country-) and [Stripe](https://stripe.com/global).

= How do I use the shortcode? =

There is a handy "Copy shortcode" button at the top and bottom of the campaign edit screen that will copy the shortcode into your clipboard.

To get started add the Kudos Donations shortcode:

~~~
[kudos campaign_id="242"]
~~~

Here is a list of the shortcode attributes:

* *button_label* = The label to display for the button.
* *campaign_id* = ID of the campaign to use for this button.
* *type* = Whether to show as a button with pop-up or just the form. Can be "button" or "form".
* *alignment* = How to align the button. Can be "left", "right" or "center"

e.g:

~~~~
[kudos button_label="Donate now" campaign_id="default" alignment="center"]
~~~~

To embed the form in the page instead of showing a button:

~~~~
[kudos campaign_id="default" type="form"]
~~~~

For general information on how to use shortcodes, please visit [this page](https://codex.wordpress.org/shortcode).

== Screenshots ==

1. The donation form in a pop-up, with the campaign goal and progress, fixed amounts and an open amount
2. Or embed the form directly in any page
3. Donors can choose a recurring donation, and how often and for how long
4. All your campaigns, with their progress and amount raised
5. The campaign editor
6. All donations, filtered by status
7. Recurring donations and their frequency
8. Connect Mollie or Stripe and see the available payment methods
9. Add a donation form with the block, as a button or embedded in the page

== Changelog ==

= 4.4.4 =
* Fix admin table pages repeating or skipping items when sorting by a column with equal values
* Match the menu icon to WordPress 7.2's outlined icons
* Use the WordPress admin colour scheme in the Kudos admin
* Fix a deprecation warning on WordPress 7.2
* Update WordPress packages
* Tested with WordPress 7.2

= 4.4.3 =
* Replace Twig with plain PHP templates for emails and receipts. The `kudos_twig_template_paths` filter has been removed
* Fix bulk-regenerated receipts including previous receipts
* Fix missing donation date in receipt email preview text
* Only load Mollie and logging libraries when needed
* Translations now come from WordPress.org language packs
* Remove unused Symfony libraries
* Licence status improvements

= 4.4.2 =
* Allow updating a donor's email address (debug mode only), also updates it with the payment provider
* Fix potential Psr namespace conflicts

= 4.4.1 =
* Use campaign name as the payment description (e.g. on checkout pages and bank statements)
* Fix bot check for forms submitted too quickly
* Prevent caching plugins from caching Kudos REST responses
* Prevent theme styles affecting the donation form
* Show donation form unstyled if its stylesheet fails to load
* Fix sideways scrolling and sticky header issues on some themes
* Add hover colour to donation modal close button
* Store new dates in UTC and show them in the site's timezone
* Update stripe/stripe-php to v23.1.0
* Update mollie/mollie-api-php to v3.17.0

= 4.4.0 =
* Add WPML and Polylang support for campaigns
* Donate button label can now be translated
* Default donate button label now shown in the page's language
* Send emails and receipts in the language of the donation page
* Show campaign ID in campaigns list
* Fix wrong help text in shortcode pop-up
* Add `kudos_{entity}_saved` and `kudos_{entity}_deleted` actions

= 4.3.9 =
* Fix missing status icon for cancelled transactions
* Fix donation buttons and messages containing apostrophes
* Improve admin table column widths
* Combine raised and goal columns in campaigns list
* Return to first page when changing sort or filters
* Fix multiple admin menu items highlighted
* Show active filter when coming from "View donations"
* Format amounts for the site's language and right-align numbers
* Update @wordpress monorepo

= 4.3.8 =
* Improve admin performance
* Faster transactions list
* Use modern WordPress admin icons
* Fix loading spinner flash when returning to a list
* Fix Stripe payment methods description
* Show Mollie payment method refresh errors as a notice
* Fix REST API adding default values for unrequested campaign fields

= 4.3.7 =
* Only load the parts of the plugin needed for each page
* Remove lodash from donation forms
* Add aria-label to donate button without text
* Show campaign currency symbol in minimum and maximum donation messages
* Fix keyboard focus escaping the donation pop-up
* Fix Kudos logo showing when branding is hidden on some themes
* Fix blank name in donation summary
* Update react-hook-form to v7.92.0
* Update nuqs to v2.10.3
* Update stripe/stripe-php to v23.0.0

= 4.3.6 =
* Improve setup step instructions

= 4.3.5 =
* Simpler setup: start with a test key and go live later
* Add a first campaign on new installs
* Default new campaigns to local currency
* Show frequency as "Monthly", "Quarterly" or "Yearly" in subscriptions table
* Show reason when Plus add-on can't be installed
* Fix "null years" in subscriptions table for continuous Stripe subscriptions
* Update mollie/mollie-api-php to v3.16.0

= 4.3.4 =
* Fix compatibility with WordPress 6.9 and 7.0
* Fix fatal error in transactions and subscriptions REST routes when requesting some columns
* Fix plugin disabling itself after a single failed request
* Ask for a review after the first live donation
* Only show licence indicator when a Plus licence is active

= 4.3.3 =
* Fix the Donations menu icon showing grey until the page has finished loading
* The highlighted item in the WordPress admin menu now follows the Kudos page you switch to
* Fix the onboarding steps not opening the right settings tab when the settings page is already open
* Fix the licence status indicator on the settings page not showing when no licence is active
* Fix the campaign list in the Kudos form block and on the transaction edit screen showing only the first 20 campaigns
* Fix the Plus tab showing "Valid until:" without a date for licences that don't expire, and show the expiry date in the site's date format

= 4.3.2 =
* Fix donation forms not loading their campaign, and donations failing, on sites using plain permalinks
* Fix the "View receipt" link on sites using plain permalinks
* Fix Kudos Donations Plus licences and updates on sites where the server reports an unexpected host name (for example when WordPress runs scheduled tasks from the command line)

= 4.3.1 =
* Added Kudos news: occasional notices about Kudos Donations in the admin. These can be turned off under Help > Advanced
* Fix the notifications dropdown not closing when clicking outside it
* Update stripe/stripe-php to v22.1.0
* Update symfony/config to v5.4.56

= 4.3.0 =
* Added Stripe payment provider, supporting one-off and recurring donations, fixed-term subscriptions and refunds
* Added onboarding flow for new installations, replacing the intro guide
* Added payment vendor column to the transactions table
* Added floating save bar when there are unsaved settings changes
* Moved admin notices into the Kudos header
* Changed: saving an API key now only switches the API mode when the current mode has no key configured
* Changed: minimum required WordPress version is now 7.1
* Fix Mollie refunds not being recorded on the transaction
* Fix duplicate transactions when Mollie resends a webhook for a recurring payment
* Fix receipts for recurring payments after the first not including the subscription cancel link
* Fix select fields showing an invalid state when the saved option is no longer available
* Update dompdf/dompdf to v3.1.6
* Update react-hook-form to v7.82.0
* Update woocommerce/action-scheduler to v4
* Update nuqs to v2.9.1

= 4.2.14 =
* Fix fatal error when viewing campaigns with no maximum donation set
* Minor admin panel fixes

= 4.2.13 =
* Fix incorrect message showing on return pop-up if campaign not yet loaded
* Fix fatal error caused by stale admin notices left over from the notice system refactor
* Update dependency mollie/mollie-api-php to v3.13.1
* Update dependency react-hook-form to v7.78.0

= 4.2.12 =
* Fix duplicate campaign button not working
* Fix some notices not showing correctly in the admin
* Fix block alignment not working
* Update wordpress monorepo

= 4.2.11 =
* Improve block placeholder in block editor
* Show admin notice when payment provider is in 'test' mode
* Admin panels can now be highlighted based on the panel URL parameter
* Admin snackbar notifications have new icons
* New notification component for regular notices
* Preparation for adding Stripe payment provider
* Fix empty duration options for recurring payments
* Plugin now short-circuits on fatal error
* Update wordpress monorepo
* Update react-hook-form to v7.77.0
* Update mollie/mollie-api-php to v3.13.0

= 4.2.10 =
* Fix success notification not shown after copying shortcode to clipboard
* Fix kudosAdminPages filter timing issue
* Various security updates
* Update dev dependencies

= 4.2.9 =
* Make single fixed value more useful by removing need to click by pre-setting the value
* Add missing container id
* Fix rare instance where donor_id is passed as a string to a new transaction
* Update dependencies

= 4.2.8 =
* Schedule open transaction checking in case of webhook failure
* Fix use tokens instead of WordPress nonces for front-end actions
* Fix unnecessary call to users rest endpoint on front-end

= 4.2.7 =
* Fix issue with missing ca-bundle causing Mollie requests to fail

= 4.2.6 =
* Various demo mode improvements
* Improve look of donation modal on mobile
* Fix php warning for missing InstalledVersions file

= 4.2.5 =
* Implement demo mode for WordPress playground
* "Show return message" now defaults to on
* Minor payment provider optimisations

= 4.2.4 =
* Fix migration notice showing for fresh installs
* Add additional attributes for custom css
* Update dependencies

= 4.2.3 =
* Fix issue where new subscriptions not appearing in the subscriptions table
* Show warning if requested admin tab not found
* Update dependencies

= 4.2.2 =
* Improve admin notice handling
* Improve handling of migration edge cases
* Move version information to Settings > Help > About
* Fix rare issue fetching campaign when cookie is invalid (e.g due to page caching)
* Update dependencies

= 4.2.1 =
* Automatically migrate campaigns to prevent front-end errors when plugin is updated automatically
* Fix error when non-admin user accesses dashboard

= 4.2.0 =
* Optimize data storage making the plugin faster and use less space
* More PHP dependencies are now scoped reducing conflicts with other plugins
* Implement lazy-loading for third-party libraries reducing memory usage
* Profile name now shown next to "Mollie ready" when connected
* Invoices renamed to receipts
* "From" and "To" fields in receipts now properly aligned
* Receipt emails now sent in donor's browser language (only for new donors)
* Automatically link all subscription payment to their subscription (not just initial payment)
* Allow multiple filters to be applied to admin tables
* Tested with WordPress 7.0
* Fix some icons missing in the admin pages
* Debug mode: Show linked entities when viewing individual details
* Update dependencies

= 4.1.6 =
* Add address column to donor table
* Fix _kudos_db_version option not being set when plugin activated
* Update dependencies

= 4.1.5 =
* Fix bug where inconsistent post results returned from rest api query
* Allow Mollie to be refreshed even it status is "not connected"
* As a failsafe, show donation form to non-logged in users even if payment vendor is not connected

= 4.1.4 =
* Fix translation issues in emails/pdfs (move translation calls out of twig templates)
* Update various dependencies

= 4.1.3 =
* Campaign optional fields now have more granular settings. Can now control visibility and requirement separately.
* Update various dependencies

= 4.1.2 =
* Fix transactions/donors/subscriptions not appearing when using php 8.2
* Fix bug with "Edit campaign" link in the block editor
* Fix form error message appearing incorrectly
* Fix error when viewing log file

= 4.1.1 =
* User wider admin wrapper for tables
* Fix missing translation calls in admin menu
* Fix page numbers not resetting when changing filter

= 4.1.0 =
* Major rework of admin pages - Transactions, Donors and Subscriptions are now rendered in react
* Add ability to view individual post details (for Transactions, Donors, Subscriptions)
* Add pagination to all admin tables
* Fixed rare issue where plugin would not activate due to a rest api error
* Update HeadlessUI to v2.2.4

= 4.0.11 =
* Debug page renamed to advanced
* Added action for bulk moving transactions between campaigns
* Added confirmation dialogue to advanced actions
* Fix recurring payments setting always disabled

= 4.0.10 =
* React-based admin pages now rewritten to TypeScript
* Fix a compatibility issue with WooCommerce where creating campaigns would return a 403 error
* Improve donation form look on small screens
* Update various dependencies

= 4.0.9 =
* Use portal in footer for rendering modal if possible
* Re-implement Jetpack Autoloader
* Implement TypeScript for the Kudos Donations block

= 4.0.8 =
* Add php scoping for Mollie and Monolog packages reducing conflicts with other plugins
* dev: Update php_codesniffer to 3.13.0

= 4.0.7 =
* Add debug action for assigning orphaned transactions to selected campaign
* Fix bug where message tab is shown even when disabled
* Update various dependencies

= 4.0.6 =
* Improve vendor ready detection in admin (now uses same logic as front-end)
* Fix 'undefined' error when only adding a live Mollie key
* Fix Mollie being in unready state after migration
* Fix deprecation warning for various block editor controls

= 4.0.5 =
* Fix issue with name and email input placeholders showing 'false'

= 4.0.4 =
* Improve campaign and settings page layout
* Show 'optional' next to Name/Email when anonymous donations enabled
* Fix Mollie settings not migration correctly
* Fix incorrect invoice number after migration

= 4.0.3 =
* Add ability to set button alignment
* Migration notice now shows "Resume migration" instead of "Update now" if already started
* Minor security fixes

= 4.0.2 =
* Fix button/form appearing before a campaign is loaded
* Add missing translation calls and domain
* Remove limit of 10 campaigns visible on campaigns page
* Show admin notice if EncryptionAwareTrait unable to decrypt option (e.g due to salt change)
* Add compatibility check during activation
* Improve migration logic for larger datasets
* Increase minimum PHP version to 7.4

= 4.0.1 =
* Update mollie-api-php to 3.0.2
* Fix deprecation warning for ToggleGroupControl component

= 4.0.0 =
* New campaigns admin page with ability to create / edit / duplicate and delete campaigns
* Can now configure most settings per-campaign rather than globally
* Complete rewrite of front-end rendering to react
* Reduced conflict with other themes and plugins by using the Shadow DOM
* Support for multiple currencies
* Improved settings pages look and feel
* Easily generate shortcodes per campaign with a helpful pop-up
* New minimum donation setting
* Allow for partial donation amounts (e.g €1.5)
* Email "from name" header can now be configured and defaults to website name
* Passwords and API Keys are now encrypted
