=== Constant Contact Forms ===
Contributors:      constantcontact, webdevstudios, tw2113, znowebdev, ggwicz, ravedev, oceas, dcooney, newyorkerlaura
Tags: constant contact, constant contact official, marketing, newsletter, contacts
Requires at least: 6.4.0
Tested up to:      7.2
Stable tag:        2.22.4
License:           GPLv3
License URI:       http://www.gnu.org/licenses/gpl-3.0.html
Requires PHP:      8.1

The official Constant Contact plugin adds a contact form to your WordPress site to quickly capture information from visitors.

== Description ==

## Work smarter, not harder. The Constant Contact Way
Create branded emails, build a website, sell online, and make it easy for people to find you—all from one place.

https://www.youtube.com/watch?v=Qqb0_zcRKnM

**Constant Contact Forms** is the easiest way to connect your WordPress website with your Constant Contact account.

-  Effortlessly create sign-up forms to convert your site visitors into mailing list contacts.
-  Customize data fields, so you can tailor the type of information you collect from your users.
-  Captured email addresses will be automatically added to the Constant Contact email lists of your choosing.
-  Have immediate access to all your Constant Contact lists to integrate with your signup forms, right from your WordPress dashboard

Not a Constant Contact customer? Sign up for a [Free Trial](https://go.constantcontact.com/signup.jsp) right from the plugin.

##How To Get Started.

1. Signup for a [Free Trial](http://www.constantcontact.com/index?pn=miwordpress). ( Existing Constant Contact users can skip this step).
2. Follow [first-time setup instructions](https://knowledgebase.constantcontact.com/articles/KnowledgeBase/10054-WordPress-Integration-with-Constant-Contact).
3. [Create your first form](https://knowledgebase.constantcontact.com/articles/KnowledgeBase/18059-Create-a-Wordpress-Form?q=create%20a%20form%20wordpress&pnx=1&lang).
4. [Add a form anywhere on your website](https://knowledgebase.constantcontact.com/articles/KnowledgeBase/30850-Add-a-Form-Created-with-the-Constant-Contact-Plugin-to-a-WordPress-Page-or-Blog-Post?lang).
5. Watch as your visitors turn into lifetime contacts!

## Development

Development of Constant Contact Forms plugin occurs on [GitHub](https://github.com/WebDevStudios/constant-contact-forms). Please see the security policy there to report any security issues. General support should start on our [WordPress forums](https://wordpress.org/support/plugin/constant-contact-forms/)

== Screenshots ==
1. Adding a New form when connected to Constant Contact account.
2. Viewing All Forms
3. Lists Page
4. Settings page
5. Basic Form

== Changelog ==

= NEXT =
* Fixed: Sites that updated from 2.19.0–2.21.0 directly to 2.22.1 or later were wrongly reported as connected from a different domain, and showed the "Constant Contact Forms has detected a different domain" notice. The stored domain check is now updated automatically.
* Fixed: The "pending update available" notice could appear before the WordPress updates screen listed the update, and requested WordPress.org on every Constant Contact admin page load. It now uses the update data WordPress already has.

= 2.22.4 =
* Fixed: Dismissing a Constant Contact admin notice with its close button was not saved, so the notice returned on the next page load. The API error and reconnect notices are shown again if a new problem occurs after being dismissed, and the update notice when a newer version is available. The "No list selected" notice is dismissed separately for each form.
* Fixed: The deleted forms notice kept listing pages and widgets after the form was removed from them, or after they were trashed or deleted. References are now re-checked before the notice is shown.
* Fixed: The deleted forms notice did not detect forms added with the Constant Contact: Single Form block, including blocks nested inside other blocks, synced patterns, templates and block widgets.
* Fixed: PHP warnings in the deleted forms notice for widgets that are inactive or in an unregistered sidebar.
* Fixed: A failed authorization code exchange (e.g. "PKCE verification failed") left a stale Connect link cached, so every retry failed. The cached link, state and code verifier are now cleared so the next Connect Now starts fresh.
* Fixed: Misleading "no available token" refresh log entries after disconnecting or deactivating. The access token timestamp is now cleared on disconnect and deactivation.
* Updated: The authorization state, code verifier and Connect link options are no longer autoloaded, preventing persistent object caches from serving mismatched values during connection. Existing installs are updated automatically on plugin update.
* Updated: Access and refresh tokens are no longer autoloaded when encryption is unavailable, matching the encrypted storage path and preventing persistent object caches from dropping a rotated refresh token. Existing installs are updated automatically on plugin update.
* Added: Front-end validation now flags email addresses with consecutive periods, a period at the start or end of the part before the @, or an incomplete domain before the form is submitted.
* Added: `constant_contact_is_valid_email()` helper and `constant_contact_is_valid_email` filter for consistent email validation.
* Updated: Server-side email validation now rejects addresses Constant Contact will not accept (e.g. `test..ing@gmail.com`) and shows a field error instead of sending them to the API.
* Updated: Form processing responses now always return arrays for submitted values and errors.
* Updated: When the Constant Contact API returns an error, the submission now completes and the site admin is emailed the submitted values along with the API error details.
* Fixed: Email addresses rejected by the Constant Contact API showed a success message even though the contact was not created.
* Fixed: Fatal TypeError when redisplaying a form after a validation error if an optional text field was left blank.
* Fixed: Fatal TypeError when a Constant Contact API email validation error was returned without the submitted values.
* Fixed: Fatal TypeError when an exception occurred while adding a contact.
* Fixed: AJAX form submissions with invalid entries received "0" instead of an error message, and invalid fields were not highlighted.
* Fixed: A stray "1" label appeared next to text, email and checkbox fields flagged as invalid; these fields now show the per-field error message instead.
* Fixed: Admin emails sent for API errors or other forced reasons no longer claim notifications are disabled when they are not.
* Fixed: Shortcodes referencing a post ID that is not a Constant Contact form now render nothing.
* Fixed: Forms could be submitted multiple times by repeatedly clicking the submit button.
* Fixed: Submitting two AJAX forms on the same page within half a second only sent the second one.
* Fixed: Non-AJAX forms rejected email addresses containing an apostrophe, and added a backslash before apostrophes and quotes in other submitted values.
* Updated: Constant Contact API requests now catch PHP errors (such as a TypeError) as well as exceptions, so an unexpected response is logged instead of causing a fatal error.
* Fixed: Fatal error ("There has been a critical error on this website") when a form was submitted with the opt-in checkbox checked and a text area filled in, and the Constant Contact API request to add the contact failed.
* Fixed: If a contact's existing notes could not be retrieved, an update request was sent to Constant Contact without a contact ID. The note is now skipped and the failure is logged.
* Fixed: Fatal TypeError when an error occurred while retrieving or updating lists, or retrieving account details or contacts, from Constant Contact.
* Fixed: A Constant Contact API error while retrieving lists could leave the list options empty for up to 24 hours. Lists are now requested again after five minutes, and lists that were already retrieved are kept.
* Fixed: Opening the Lists screen while the Constant Contact API was unavailable deleted the site's lists, which could prevent forms from accepting signups until the next successful sync.
* Security: The form title heading level, label placement and address field settings are now validated or escaped when a form is displayed, preventing stored cross-site scripting (XSS) by users who can edit forms. Props Shaban Abid for responsibly disclosing the heading level issue.

= 2.22.3 =
* Fixed: E_COMPILE_ERROR error in PHP version 8.1 due to use of null return type. Props @stevoli for pointing this out.

= 2.22.2 =
* Fixed: Release package was missing compiled CSS and JavaScript files.

= 2.22.1 =
* Added: Manual API Test button.
* Updated: Implement a real cron-based token health-check safety net.
* Fixed: Connecting from one account then manually disconnecting and trying to connect to another account would still show you logged into the first account.
* Fixed: Correct get_option default bug in proactive refresh check.
* Fixed: Base refresh threshold on real _ctct_expires_in instead of hardcoded 82800.
* Fixed: Detect array-shaped errors and HTTP 401 in class-client.php.
* Fixed: Reduce refresh_token race condition and remove unbounded recursion.
* Fixed: Remove http/https protocols from connecting URL hash comparisons to prevent disconnect detection when protocol is changed.
* Fixed: Fatal TypeError when replaying missed API requests referencing removed form fields. Props https://github.com/rodrigo-arias
* Fixed: Custom fields being dropped reported by Props rodrigo-arias.
* Fixed: Only one text area (note) was supported for submission to Constant Contact.
* Fixed: Encryption Ready checks.
* Fixed: Opt-in settings page not saving.
* Fixed: Exclude dev files that were being included in the release.
* Security: Login opt-in now only subscribes users after successful authentication.
* Security: Login, comment, and registration opt-ins now only accept lists configured in the opt-in settings, and only when that opt-in location is enabled.
* Security: Akismet spam checks now only send an allowlist of request headers instead of all server variables.
* Security: Escape Constant Contact custom field labels displayed in the form editor.

= 2.21.0 =
* Updated: Temporarily removing the forced disconnection and API key removal, when domain differences are suspected. Added logging indicating we got to that point.
* Updated: Force logging before various logging lines to help ensure we're going to log troubleshooting data.
* Updated: Wording of connection status in upper right corner for better clarity.
* Updated: Removed PHP version requirement checks that are now handled by WordPress
* Added: Reduced potential race conditions with initial authentication process.
* Added: Token issued, current, and estimated expiration times to status page.
* Fixed: Conditionally add anniversary details in successful signup log, if anniversary field used.

= 2.20.0 =
* Updated: Reduced race conditions that were potentially contributing to connection stability.
* Updated: Increased logging of various requests for better troubleshooting support.
* Updated: Removed WP Cron integration in favor of real-time "need to refresh" checking.
* Updated: Removed legacy code used with previous API version.
* Updated: CMB2 bundled library.
* Fixed: potential errors with hash comparisons from 2.19.0 changes.

= 2.19.0 =
* Added: Domain comparison for current site and stored token's original site. Will disconnect the current viewed install if mismatched, in order to preserve original connection pairing.
* Fixed: Invalid nested paragraph markup in settings pages.
* Fixed: adjust shortcode "copy" button if not on HTTPS, handles compatibility with browser clipboard API.
* Updated: Wording regarding connection status for connect/disconnect buttons.
* Updated: Early return for AJAX requests in spots that check on API token status.
* Updated: Links in plugin list

= 2.18.0 =
* Added: Revised refresh process to be more permissible of failures that are not expired refresh token related. Thanks JoeyYax.
* Updated: "Connect now" screen UI.
* Updated: details and visuals for the embed block.
* Updated: small visuals for WP 7.0.
* Updated: Extra error handling from empty API responses.
* Updated: internal code organization.
* Fixed: errors when deleting a form.
* Fixed: JS errors from CAPTCHA settings UI hiding, elsewhere in admin.

= 2.17.0 =
* Added: Hide UI of non-selected Captcha services until selected for usage.
* Added: Details regarding list status in Constant Contact account, to our forms list.
* Added: Email status or address destination column to Forms list table.
* Added: Messaging regarding user accounts on connect screen if a non-production install.
* Fixed: Issues around website field type not saving to custom field
* Updated: Moved custom field cap to 50 to match allowed contact field limit.
* Updated: Minor UI details around accessibility, wording, capitalization, visual spacing.

= 2.16.2 =
* Fixed: Errors regarding Captcha services
* Fixed: Warnings about array offsets.

= 2.16.1 =
* Updated: Amended some approaches in authentication process after previous release caused issues.
* Updated: return values for more precise troubleshooting
* Updated: delete code flag for manual reconnection on plugin deactivation.

= 2.16.0 =
* Added: Cloudflare Turnstile support
* Fixed: PHP warnings about name values from connected Constant Contact account.
* Updated: Revised API refresh token process to try and take a more active approach instead of just WP Cron based.
* Updated: Logging messages and data for troubleshooting API issues.
* Updated: Default language values for CAPTCHA services. Let the service autodetect instead of force English.
* Updated: Moved messaging about DISABLE_WP_CRON out of a notification and into Constant Contact Forms area top bar.

= 2.15.2 =
* Fixed: Fatal errors regarding strings and addition vs concatenation.

= 2.15.1 =
* Fixed: Compatibility issues around Monolog logger and other plugins using different versions.
* Fixed: PHP notice around custom fields if not managing to connect.
* Fixed: CMB2 Attached Post potential conflict with other plugins.
* Updated: aria-label wording for better compliance.

= 2.15.0 =
* Added: Moves PHP minimum requirement to version 8.1 or higher.
* Added: Anniversary and birthday form fields.
* Added: Max length limit to Form builder and our custom field inputs.
* Added: List display of existing custom fields from your Constant Contact Accout at bottom of form builder.
* Added: Reminder to set a list for a form, when connected.
* Fixed: Label style application for some positions.
* Updated: Adjusted logic regarding version 2.0.0 "major upgrade" admin notification.
* Updated: Show messaging in "Opt in" setting tab when not connected.
* Updated: Log library version.
* Updated: Improved log timestamp formats to make more visual sense.
* Updated: Removed internationalization files to rely on wordpress.org translations.

= 2.14.2 =
* Fixed: errors regarding Google reCAPTCHA v3 javascript variables.

= 2.14.1 =
* Fixed: Dashicon getting escaped instead of displaying, in custom menu spot.

= 2.14.0 =
* Fixed: Issues with Google reCAPTCHA version 3 and forms submitted without page refresh.
* Fixed: Logic around notification display in case manual intervention is needed.
* Added: Per-form field setting for a max-width value as a percentage.
* Added: Ability to choose the address type for address field. Example: home, work, other.
* Updated: Small visual indicators and wording for if connection issues exist.
* Updated: Visual details around "required" field indicators on forms, as well as accessibility improvements.
* Updated: Various PHP warnings and notices.

= 2.13.0 =
* Fixed: Details around address data retrieval from Constant Contact, used in disclosure text.
* Updated: Added extra theme compatibility for popular themes.
* Updated: Removed "edit" link on frontend form display to avoid potential confusion.
* Updated: Adjusted details around cron jobs related to API token tasks.
* Added: Admin area "edit form" link output for chosen form in Constant Contact Forms Block.
* Added: Keywords for Elementor widget integration.
* Added: Dedicated color picker for form title display.
* Added: Ability to display form horizontally when using just the email field.

== Upgrade Notice ==
* Multiple changes and logging around connectivity for better stability and also trail leaving for troubleshooting.

== Frequently Asked Questions ==

#### Installation and Setup
[HELP: Install the Constant Contact Forms Plugin for WordPress to Gather Sign-Ups and Feedback](https://knowledgebase.constantcontact.com/email-digital-marketing/articles/KnowledgeBase/10054-Install-the-Constant-Contact-Forms-plugin-for-WordPress-to-gather-sign-ups-and-feedback?lang=en_US)

#### Constant Contact Forms Options
[HELP: Add email opt-in to a WordPress Form created with the Constant Contact plugin](https://knowledgebase.constantcontact.com/email-digital-marketing/articles/KnowledgeBase/18260-Add-email-opt-in-to-a-WordPress-Form-created-with-the-Constant-Contact-plugin?lang=en_US)

#### Frequently Asked Questions
[HELP: Enable Logging in the Constant Contact Forms for WordPress Plugin](https://knowledgebase.constantcontact.com/email-digital-marketing/articles/KnowledgeBase/18491-Enable-logging-in-the-Constant-Contact-Forms-for-WordPress-Plugin?lang=en_US)

#### Constant Contact List Addition Issues
[HELP: Troubleshooting List Addition Issues in the Constant Contact Forms Plugin for WordPress](https://knowledgebase.constantcontact.com/email-digital-marketing/articles/KnowledgeBase/18539-Troubleshooting-list-addition-issues-in-the-Constant-Contact-Forms-Plugin-for-WordPress?lang=en_US)

#### cURL error 60: SSL certificate problem
[HELP: WordPress cURL Error 60: SSL Certificate Problem](https://knowledgebase.constantcontact.com/email-digital-marketing/articles/KnowledgeBase/18159-WordPress-cURL-error-60-SSL-certificate-problem?lang=en_US)

#### Add Google reCAPTCHA to Constant Contact Forms
[HELP: Add Google reCAPTCHA to Your WordPress Sign-up Form to Prevent Spam Entries](https://knowledgebase.constantcontact.com/email-digital-marketing/articles/KnowledgeBase/17880-Add-Google-reCAPTCHA-to-your-WordPress-sign-up-form-to-prevent-spam-entries?lang=en_US)

#### How do I include which custom fields labels are which custom field values in my Constant Contact Account?
You can add this to your active theme or custom plugin: `add_filter( 'constant_contact_include_custom_field_label', '__return_true' );`. Note: custom fields have a max length of 50 characters. Including the labels will subtract from the 50 character total available.

#### Which account level access is needed to connect my WordPress account to Constant Contact?
You will need to make the connection to Constant Contact using the credentials of the account owner. Campaign manager credentials will not have enough access.

#### Error: Please select at least one list to subscribe to.
Some users are experiencing errors when upgrading from an older version of the plugin. If you are receiving an error "Please select at least one list to subscribe to" on your form submissions we recommend "Sync Lists with Constant Contact", this can be found in your admin dashboard Contact Form > Lists. If problem still persists we recommend recreating the form from scratch.

#### Version 2.0.x
Version 2.0.0 of this plugin is a significant release, including both security and feature updates. After updating to version 2.0.0, you will be required to reconnect the plugin to your Constant Contact account & reselect the lists associated with your forms.
