=== Kudos Donations - Donation Forms for Mollie & Stripe ===
Contributors: iseardmedia
Tags: donation, fundraising, recurring donations, mollie, stripe
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 4.4.3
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

= 4.4.3 =
* Emails and PDF receipts are now built with plain PHP templates instead of Twig, making the plugin smaller. The `kudos_twig_template_paths` filter has been removed
* Fix regenerating several receipts at once, where each PDF also contained the receipts generated before it
* Fix the donation date missing from the receipt email's preview text
* Faster page loads: the Mollie and logging libraries are now only loaded when they are used
* Translations now always come from the WordPress.org language packs
* Remove symfony's unused lazy proxy framework
* Remove unused symfony/dotenv library
* Licence status improvements

= 4.4.2 =
* It's now possible to update a donor's email address (debug mode needs to be enabled first) which also updates it with the payment provider too
* Fix potential Psr namespace conflicts by scoping Psr to Kudos

= 4.4.1 =
* Payments are now described with the campaign name instead of an internal reference, so donors see e.g. "Save the Whales" rather than "Transaction (ktr_123)" in Stripe Checkout, on Mollie's payment page and on their bank statement. Mollie subscriptions add their reference, e.g. "Save the Whales (ksu_202612)"
* Fix the check that rejects donation forms submitted too quickly by bots, which never triggered
* Kudos REST responses now tell caches not to store them, so a caching plugin can't keep showing a donor's payment as unpaid on the return page
* Theme styles such as letter-spacing or text alignment no longer change how the donation form looks
* If the donation form's stylesheet fails to load, the form now still shows (unstyled) instead of an empty space, and the browser console says which file failed
* Fix pages with a donation form scrolling sideways or losing sticky headers on some themes, and the page jumping sideways when the donation modal opens
* The donation modal's close button now changes colour on hover
* New donations, donors, campaigns and subscriptions are now stored with their creation time in UTC, whatever the database server's timezone. Their dates in the admin, on receipts and in emails are shown in the site's timezone, so a donation just after midnight no longer shows the previous day. Earlier records keep the time the database server recorded
* Update Stripe PHP library to 23.1.0
* Update Mollie PHP library to 3.17.0

= 4.4.0 =
* Campaigns can now be translated with WPML or Polylang. One campaign works in every language, so donations and the goal stay together. Translate the campaign's text under WPML → String Translation (or Languages → Translations in Polylang)
* The donate button label can be translated in WPML's translation editor
* Donate buttons without a label of their own now show "Donate now" in the page's language, instead of always in English
* Fix the shortcode pop-up describing "Display as" with the help text for payment frequency, and the "Edit:" page title not being translatable
* Donation emails and receipts are now sent in the language of the page the donor used, instead of their browser's language
* The campaigns list shows each campaign's ID next to its name, for use in shortcodes and when translating with WPML or Polylang
* Developers: new `kudos_{entity}_saved` and `kudos_{entity}_deleted` actions (e.g. `kudos_campaign_saved`) fire when campaigns, transactions, donors and subscriptions are saved or deleted

= 4.3.9 =
* Fix cancelled transactions not showing a status icon
* Fix donation buttons not showing when their label contains an apostrophe (e.g. "St John's"), and messages with an apostrophe being cut short
* Admin tables use their space better: short columns are narrower, leaving more room for names and campaigns
* The campaigns list shows the amount raised against the goal in a single column, and no longer shows an empty progress bar for campaigns without a goal
* Changing the sort or clearing filters in a table now returns to the first page, and clearing filters keeps the current sort
* Only the current page's icon in the admin menu is highlighted, making it clearer where you are
* "View donations" from a donor, campaign or subscription now says what the transactions list is showing, with a link to show all
* Amounts in admin tables are formatted for your language (e.g. €2,000.00), and amounts, counts and dates are right-aligned
* Update @wordpress monorepo to latest versions

= 4.3.8 =
* Kudos admin pages re-render less often, making them more responsive
* Fix a loading spinner briefly showing when going back from an edit page to its list
* The admin now uses the same icons as the modern WordPress admin, and the menu's active tab marker sits neatly on the header line
* Correct the Stripe payment methods description, which mentioned Stripe's Payment Element instead of Stripe Checkout
* Show Mollie payment method refresh errors as a pop-up notice, like other notices
* The transactions list loads faster, as it no longer fetches unused campaign and subscription details
* Fix the REST API filling in default values, such as the currency, for campaign fields that weren't requested

= 4.3.7 =
* Improve Kudos Donations only loading the parts it needs for each page. This is an ongoing job to improve performance.
* Donate button now applies an aria-label when no button text specified
* Donation forms load faster, as they no longer need the lodash library
* Fix keyboard navigation escaping the donation pop-up after moving to the next step
* The minimum and maximum donation messages now show the campaign's currency symbol, instead of "euro" or the currency code
* Fix the donation pop-up showing the Kudos logo when branding is hidden, on themes that don't load the WordPress footer
* Fix the donation summary showing a blank name when the donor entered an email address but no name
* Update react-hook-form to 7.92.0
* Update nuqs to v2.10.3
* Update stripe/stripe-php to v23.0.0

= 4.3.6 =
* The setup steps now explain what to do next, such as how to add the donation form to your site

= 4.3.5 =
* Simpler setup: connect Mollie or Stripe with a test key and start straight away, then go live when your account is ready
* New installs come with a ready-to-use first campaign, and setup now tracks when your donation form is live on your site
* New campaigns default to your local currency, based on your site's timezone (or its language when no timezone city is set)
* Fix the subscriptions table showing "null years" as the length of continuous Stripe subscriptions
* The subscriptions table now shows the frequency as "Monthly", "Quarterly" or "Yearly", the same as the donation form
* When the Plus add-on can't be installed, the Plus tab now says why, for example when the licence has expired or was not recognised
* Update mollie/mollie-api-php to v3.16.0

= 4.3.4 =
* Kudos Donations now works on WordPress 6.9 and 7.0 again, instead of requiring WordPress 7.1
* Fix the transactions and subscriptions REST routes failing with a fatal error when only some columns are requested
* After the first live donation, ask once whether you would leave a review on WordPress.org
* The settings page now only shows the licence indicator when a Kudos Donations Plus licence is active, labelled "Plus licence active"
* Fix Kudos Donations switching itself off, including all donation forms, after a single failed request. It now only does so when it cannot start at all, and tries again after an update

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

= 3.4.2 =
* Add new filter for adjusting the frequency options (kudos_frequency_options)
* Fix issue with subscriptions sometimes failing to create
* Update dependencies

= 3.4.1 =
* Add campaign name to kudos_payment_description filter parameters

= 3.4.0 =
* Add ability to show campaign name in the email receipt
* Update dependencies

= 3.3.0 =
* Fix various security issues
* Update dependencies

= 3.2.9 =
* Add notification with information about upcoming 4.0.0 release
* Update tested up to version to 6.7
* Update Mollie php library
* Update other dependencies

= 3.2.8 =
* Show available payment methods in Mollie tab under Refresh API

= 3.2.7 =
* Fix modal sometimes not in front of content
* Update dependencies

= 3.2.6 =
* Add maximum donation setting
* Update dependencies

= 3.2.5 =
* Add notice for upcoming major Kudos Donations update
* Add various missing translation strings
* Update WordPress tested up to version to 6.6
* Fix potential security issues
* Remove unused code and settings

= 3.2.3 =
* Update dependencies
* Add hooks for accessing the container

= 3.2.2 =
* Fix issue where sometimes the payment summary would not display

= 3.2.1 =
* Add new filter for changing the subscription cancellation URL (kudos_cancel_subscription_url)
* Upgrade postcss to 8.*
* Upgrade WordPress packages

= 3.2.0 =
* Subscriptions can now be canceled by donor (via email receipt) without restrictions
* Fix email subscriptions sometimes not canceling from email link
* Update dependencies

= 3.1.7 =
* Add 'kudos_payment_description' filter
* Fix 'kudos_email_from_name' filter
* Update dependencies

= 3.1.6 =
* Test compatability with WordPress 6.2
* Update dependencies

= 3.1.5 =
* Allow Mollie to connect with either test or live key. Previously both were required.
* Tested compatibility with WordPress 6.0
* Update dependencies

= 3.1.4 =
* Improve email compatibility
* Fix Kudos icon issues with iOS
* Update dependencies (Mollie, Twig)

= 3.1.3 =
* Tested compatibility with WordPress 5.9
* Fix theme colour panel in settings
* Update dependencies (Mollie, Tailwind CSS, Twig etc.)

= 3.1.2 =
* Remove Mollie settings from export
* Rename 'Debug' page to 'Tools' and always make visible
* Remove unused plugin files

= 3.1.1 =
* Prevent interacting with form once submit button pressed
* Display goal in localized format
* Fix various CSRF security flaws
* Various memory usage optimizations
* Update Mollie API client to 2.39.0
* Update ActionScheduler to 3.4.0

= 3.1.0 =
* *NEW* Spam protection option (enabled by default). Automatically adds a honeypot field and timer for form to prevent/reduce spam.
* *NEW* Improved "Welcome Guide" making it easier to get started with Kudos Donations
* Option to disable [kudos] shortcode. If not needed this will prevent CSS/JS from loading on pages without Kudos.
* Upgrade to Block API version 2. This increases the min WordPress version to 5.6.
* Simplify completed payments settings (it is no longer possible to have a custom return url AND a pop-up message)
* Fix issue with recurring payments not getting added to transactions
* Fix bug with subscription cancellation
* Add "Sync payments" and "Add missing transactions" commands to Debug actions
* Change logging to database storage
* Misc logging improvements including more information when emails fail
* Add "Clear object cache" to debug actions
* Add white background to form elements
* Rearrange debug actions page
* Update Mollie API client to 2.38.0
* Update ActionScheduler to 3.3.0
* Update TailwindCSS to 2.2.17
* Minor block bug fixes

= 3.0.0 =
* *NEW* You can now add a donation form without using a button or popup. This can be selected in the side panel when placing a Kudos block, or if using the shortcode by adding the attribute type="form".
* *NEW* Allow adding additional funds to campaign. Useful if you receive donations for your campaign outside of Kudos.
* *NEW* Add ability to choose custom theme color.
* Log file is cleared once it reaches 2MB.
* Implementation of dependency injection using PHP-DI. This will result in faster, cleaner and easier to maintain code.
* Switch to Laravel-Mix for building assets.
* Move goal icon in front of goal amount.
* Update Mollie API client to 2.36.1
* Update ActionScheduler to 3.2.1
* Update TailwindCSS to 2.2.4
* Update Monolog to 2.3.1

= 2.7.0 =
* Add goal progression to campaigns. Disabled by default, this can be enabled per campaign and shows a percentage bar of how much the campaign has already raised as well as how much the currently selected amount will progress the campaign.
* Improve navigation buttons on mobile
* Upgrade TailwindCSS to 2.1.4
* Upgrade Mollie API client to 2.32.0 (reduces plugin filesize)
* Upgrade Action Scheduler to 3.2.0
* Fix amount not resetting if Amount type "Open" selected

= 2.6.0 =
* Improve look and use on mobile
* Increase size on larger screens
* Add option to place donate modal markup in footer (for compatibility troubleshooting)
* Accessibility related improvements
* Add asterisk to required fields
* Pressing enter on form now same as clicking 'next' button
* Add more missing translation function calls
* Fix uncaught exception on transactions table if campaign empty
* Fix empty line in address if no business name (Donors table)

= 2.5.1 =
* Add missing translation function calls
* Fix payment cancelled message not appearing
* Improve subscription cancellation logic
* Replace deprecated array_key_exists function
* Various minor visual tweaks

= 2.5.0 =
* Add optional "message" field to donation form. This can be enabled per campaign under "Campaign details".
* Change 'country' field to drop-down select
* Change 'back' and 'close' icon colors on modal to grey
* Fix missing screen options pull-down on table pages
* Upgrade TailwindCSS to 2.1.2
* Upgrade Twig 2 to Twig 3
* Upgrade Mollie API client to 2.31.1
* Change minimum PHP version to 7.2
* Switch from node-sass to Dart Sass
* Switch to using sanitize_callbacks to sanitize all rest data

= 2.4.7 =
* Various visual tweaks to the donation form
* Add 'backface-visibility' css rule to logo to ensure it remains visible when animating
* Fix some buttons on settings page not animating when busy
* Revert to using css rule 'initial' instead of 'unset' to avoid style clashes
* Resolve jQuery.fn.focus() event shorthand deprecation
* Update dependencies

= 2.4.6 =
* Add error message if campaign not found or Mollie not connected, displayed on front end and only to admins
* Add icon to 'select' form elements
* Fix campaign id sometimes changing on save
* Fix subscriptions allowing a total of 1 payment being created when using multiple buttons per page
* Change new campaign donation type to 'One-off'
* Tweak logo animation
* Update dependencies

= 2.4.5 =
* Fix clash with jQuery
* More logging improvements

= 2.4.4 =
* Accessibility improvements
* Improve javascript to avoid conflicts
* Reduce size of public-facing javascript file
* Correct typo on address slide

= 2.4.3 =
* Increase CSS selector specificity to help prevent clashes with theme/plugins
* Reduce number of css files and overall size
* Add "Secure payment by Mollie" to payment page
* First value field now in focus when modal opened
* Upgrade jquery-validation to 1.19.3 - fixes deprecation warnings

= 2.4.2 =
* Improve settings sanitization
* Fix query var handling for front-end kudos_action
* Logging improvements
* Upgrade Twig to 2.14.4

= 2.4.1 =
* Fix migration issue with Mollie connected status

= 2.4.0 =
* Add API check for Mollie recurring payments' ability. Please see [here](https://help.mollie.com/hc/articles/214558045-What-are-the-conditions-for-the-use-of-Recurring-) for more detail.
* Add additional theme colours
* Change default donation type to oneoff
* Improve campaign settings sanitization
* Fix critical error when incorrect API key format used
* Fix minor theme inconsistencies
* Move Mollie settings to serialized array
* Added more debug actions / debug page now accessible without being enabled

= 2.3.8 =
* Allow more flexibility in translation of 'I agree' boxes

= 2.3.7 =
* Add separate "privacy policy" option
* Update Mollie API client
* Fix translation error
* Fix incorrect business name database constraint

= 2.3.6 =
* Compatibility with WordPress 5.7
* Filter improvements

= 2.3.5 =
* Fix settings import
* Update TailwindCSS to 2.0.3

= 2.3.4 =
* Add 'Business name' to address fields
* Fix campaign table warnings
* Combine Advanced/Help settings tabs
* Minor improvements to Mollie settings
* Improvements to REST routes

= 2.3.3 =
* Fix address fields not showing
* Improve settings defaults for campaign and theme

= 2.3.2 =
* Add 'goal' to campaigns
* Further improvements to subscription cancellation
* Update hooks and filters

= 2.3.1 =
* Display campaign_id in campaign header on settings page
* Fix issues with canceling subscriptions
* Fix various missing translations caused by webpack compression
* Various other minor fixes

= 2.3.0 =
* Reworked campaigns, greatly simplifying shortcodes and configuration
* Improved settings page
* Switch to REST api to create transactions
* Added welcome guide when settings page first visited
* Added "Help" tab to settings page with useful links
* Fixed issue with email used in test mode not working in live
* Fixed issue with email when "From address" left blank

= 2.2.0 =
* Add ability to change donation type (subscription, one-off or both) to each button
* Add ability to export/import settings
* Terms and conditions checkbox not shown if no URL provided in settings
* Remove hook for clearing log as this did not work consistently
* Fix transactions link on campaigns page
* Various text/translation fixes

= 2.1.1 =
* Fix missing Dutch translations
* Remove unnecessary option to disable Action Scheduler

= 2.1.0 =
* Add option to select 'both' for amount type
* Workaround to fix missing translations from translate.wordpress.org
* Log is now cleared every midnight
* Fix issues with payments over 999
* Fix email address not validating correctly
* Fix various jQuery deprecations
* Fix twig cache issue by clearing cache on activation

= 2.0.8 =
* Add 'Recreate database' action to debug menu
* Add confirmation pop-up to debug actions
* Update libraries
* Minor bug fixes

= 2.0.7 =
* Campaign label no longer defaults to page/post title
* Improve look of fixed amount buttons (now limited to 4)
* Fix REST_API error for mollie/admin in WordPress 5.6
* Fix some visual changes introduced in Twenty Twenty-One
* Text changes
* Minor bug fixes

= 2.0.6 =
* Fix unknown index errors on tables
* Fix 'Sync campaign labels' action adding blank campaigns
* Update TailwindCSS to 2.0.1
* Update Dutch translations

= 2.0.5 =
* Fixed error deleting donors
* Fix slashes appearing in address
* Add select column for table search
* Add 'Last Donation' column to campaign table
* Add debug option to sync campaigns
* Add more Dutch translations
* Add more hooks
* Use object cache for database queries
* Improve debug logging

= 2.0.4 =
* Added campaigns table
* New campaign block settings allows you to select previous campaigns or add new one

= 2.0.3 =
* Fix modal header not showing correct text
* Fix translations
* Fix debug actions not redirecting to correct tab

= 2.0.2 =
* Add ability to search by campaign in transactions table
* Update Dutch translation

= 2.0.1 =
* Add ability to clear twig cache from the debug menu

= 2.0.0 =
* *Plugin completely rewritten*
* Significantly reduced size and increased speed
* Brand new settings page built on React
* Ability for customers to create subscriptions
* Ability to switch between open and fixed donation amounts
* Action scheduler integration for quicker payments/emails

= 1.1.0 =
* *Added* - Email receipts - You can now configure email server settings and enable automatic email receipts
* *Added* - Invoices - PDFs now generated for each successful transaction and are available from the transactions table
* *Added* - Donor search bar to transactions
* *Fixed* - Input checks for API Key type

= 1.0.2 =
* *Added* - transactions table now shows record count per filter
* *Added* - return message now shows currency symbol
* *Fixed* - if log file cannot be written this no longer prevents plugin from working
* *Fixed* - export now only exports transaction in current view (all/live/test)
* *Fixed* - incorrect record count on transaction table

= 1.0.1 =
* *Added* - ability to export transactions
* *Fixed* - missing defaults from Kudos button block
* *Fixed* - missing Dutch translations

= 1.0 =
* Initial release
