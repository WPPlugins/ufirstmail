=== UfirstMail - Email Marketing, Newsletters & Automation ===
Contributors: iamfortunatus
Tags: email marketing, newsletter, email automation, mailing list, smtp
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Email marketing for WordPress. Signup forms, newsletters, automated email sequences and reports. No subscriber fees, and your list stays yours.

== Description ==

**Send newsletters and automated emails from your own WordPress site, with no monthly plan and no fee that grows with every subscriber.**

UfirstMail is an email marketing plugin that covers the whole job in one place: grow a mailing list with signup forms, send newsletters and campaigns, run welcome series and drip emails on autopilot, and see exactly who opened and clicked. Your subscribers, campaigns and reports live in your own WordPress database, so you own your list and can export it any time.

Add a signup form, write a campaign, press send. That is the whole idea.

= Why people choose UfirstMail =

* **Send your first newsletter in minutes.** A starter list and signup form are created when you activate. Add your sender details, connect your mail service, and send.
* **No subscriber limits, no locked features.** Everything in this plugin is free, with no upgrade nag and no trial. You only pay your own email service for delivery, and many have a generous free tier.
* **Your list, your data.** Contacts, campaigns and reports stay in your database. Import from a CSV and export whenever you like.
* **Send with the service you already use.** Pick Amazon SES, Mailgun, SendGrid, Brevo, Postmark, SparkPost, Elastic Email, SMTP2GO, Resend, Gmail, Microsoft 365 or any SMTP server. Save several and choose a default. Passwords and API keys are stored encrypted.
* **Built for inboxes and for trust.** Every email carries an unsubscribe link and your postal address. One-click unsubscribe headers, bounce and complaint handling and suppression of people who opted out are built in.

= How it works =

1. **Collect subscribers** with a form you place anywhere on your site, or import a list you already have.
2. **Send** a newsletter now or schedule it, or set up a welcome series that runs by itself.
3. **Learn** which emails get opened and clicked, and follow up with the people who did not open.

= Connect the email service you already use =

* Choose your service from a simple picker. Most connect with an API key, so there is no SMTP setup to get wrong.
* Save more than one connection and pick the default. Send a campaign through a different one when you want to.
* Add a spare: if the default cannot send because of a problem with the service, UfirstMail tries the spare once.
* Send WordPress's own emails (password resets, order emails) through the same default connection.
* Moving from WP Mail SMTP, Easy WP SMTP, FluentSMTP, Post SMTP, WP SMTP (Solid Mail) and Gmail SMTP? Import your settings in one click. The other plugin's settings are only read, never changed.
* Test each connection with a real email, and see when it last passed.
* Bounces and spam complaints from your service stop further emails to those people.

= Grow your email list =

* Signup forms you can drop anywhere with the shortcode `[ufmail_form id="1"]`.
* Double opt-in, a consent checkbox, and a thank-you message or redirect. Spam protection is built in.
* Embed a form on a website that is not WordPress with a one-line snippet.
* Import a CSV, import your WordPress users, or add people one by one.
* Lists, tags and saved segments keep your audience organised.
* Works with AcquisitionSuite, our free lead capture plugin: leads from its gated downloads, forms and funnels can go straight into your UfirstMail lists.

= Send newsletters people open =

* Write in the editor, pick a layout, preview it, and send yourself a test.
* Send now or schedule for later. Sending is throttled and keeps going in the background through WP-Cron.
* Personalise with the subscriber's name and other details using merge tags.
* Aim precisely: choose lists and tags, use saved segments, or build rules such as "has a tag", "joined after a date" or "on a list".
* A frequency limit protects your readers from getting too much email.

= Follow up with one click =

From any campaign report, resend to the people who did not open it. UfirstMail makes a draft copy for you to review, aimed only at people who were sent it, did not open it and are still subscribed.

= Email automation with sequences =

* Welcome series and drip emails that start when someone subscribes, joins a list, gets a tag, or when you add them.
* Each email can wait a set time, go out at a time of day, and skip weekends.
* Make later emails depend on what the person did: send only to people who opened, did not open, clicked or did not click an earlier email.
* People can leave a sequence early when they get a tag, join a list or click a link.

= See what works =

* Opens, clicks, devices and link-by-link results for every campaign.
* Unsubscribes, bounces and spam complaints, plus subscriber growth over time.
* A dashboard health check that tells you what to fix to get more of your email delivered.

= Stay on the right side of the rules =

* Unsubscribe link, preference centre and postal address in every email.
* A consent history for each contact.
* Works with the WordPress privacy tools for personal data export and erase, and adds suggested wording for your privacy policy.
* Open and click tracking can be switched off.

= Who it is for =

Bloggers and publishers with a newsletter, small businesses with customers to keep in touch with, course creators and membership sites, charities and clubs, and agencies who want one tool for client sites without per-subscriber pricing.

= UfirstMail Pro (optional, separate plugin) =
Everything above is free, with no limits. If you want more, a separate plugin called UfirstMail Pro adds A/B subject tests, smart follow-ups, behaviour segments, custom fields, a full REST API, outgoing webhooks and WP-CLI commands, and lets events from other plugins (a WooCommerce order, a form submission, a membership or a course) start and stop your sequences, with sales and audience reports. See the [UfirstMail Pro plans](https://ufirstmail.ufirstdev.com/pricing/). UfirstMail never contacts that website, and nothing in UfirstMail is locked or time-limited.

= Made by UfirstDEV Technologies =
UfirstMail is built and maintained by [UfirstDEV Technologies](https://ufirstdev.com/). Guides, news and support are on the [UfirstMail website](https://ufirstmail.ufirstdev.com/).

= Other plugins by UfirstDEV =

* **[AcquisitionSuite](https://wordpress.org/plugins/acquisitionsuite/)** (free on WordPress.org): lead capture with gated downloads, forms and lead funnels. It can add each lead to your UfirstMail lists.
* **[SynaPost](https://wordpress.org/plugins/synapost/)** (free on WordPress.org): plan, write and schedule blog posts with AI help.
* **[OnePage Sale](https://onepagesale.app/wordpress)**: a one-product sales page with orders built in, without WooCommerce.

You can see them under UfirstMail > Other plugins. That list is part of UfirstMail: nothing is downloaded to show it, and a plugin is only installed if you click Install in the WordPress plugin window. Site builders can hide the screen with `add_filter( 'ufmail_show_other_plugins', '__return_false' );`.

= For developers =

* A REST API to add subscribers from other websites and apps. Keys are hashed and revocable, safe for web pages, and can be locked to a website and to specific lists.
* PHP helpers: `ufmail_subscribe()`, `ufmail_sync_contact()`, `ufmail_update_contact()` and `ufmail_enroll()`.
* Filters for segment conditions, sequence triggers and merge tags, and a `ufmail_capability` filter for who can manage email.

= A note on deliverability =
Good delivery needs a proper SMTP service, a sending domain with SPF, DKIM and DMARC set up, and subscribers who asked to hear from you. UfirstMail helps with the last part. The rest is up to your domain and your email provider.

= A note on WP-Cron =
Scheduled and background sending runs on WP-Cron, which only fires when your site gets visits. For on-time sending on a quiet site, add a real cron job that calls `wp-cron.php` every minute and set `DISABLE_WP_CRON` to true.

= External services =
UfirstMail does not contact any service run by its authors. It talks to these only when you set them up:

* **The email service you connect.** Every email you send, including its recipient, subject and content, goes to the service you set up under Settings > SMTP so it can be delivered. Nothing is sent to a service you have not set up, and which one you use is your choice. Depending on what you choose, UfirstMail sends to your own SMTP server, or to one of these services' sending interfaces (with the API key or credentials you enter):
  * Amazon SES: `email.REGION.amazonaws.com` or `email-smtp.REGION.amazonaws.com`. [Terms of service](https://aws.amazon.com/service-terms/), [privacy policy](https://aws.amazon.com/privacy/)
  * Mailgun: `api.mailgun.net` or `api.eu.mailgun.net`. [Terms of service](https://www.mailgun.com/legal/terms/), [privacy policy](https://www.mailgun.com/legal/privacy-policy/)
  * SendGrid: `api.sendgrid.com`. [Terms of service](https://www.twilio.com/en-us/legal/tos), [privacy policy](https://www.twilio.com/en-us/legal/privacy)
  * Brevo: `api.brevo.com`. [Terms of service](https://www.brevo.com/legal/termsofuse/), [privacy policy](https://www.brevo.com/legal/privacypolicy/)
  * Postmark: `api.postmarkapp.com`. [Terms of service](https://postmarkapp.com/terms-of-service), [privacy policy](https://postmarkapp.com/privacy-policy)
  * SparkPost: `api.sparkpost.com` or `api.eu.sparkpost.com`. [Terms of service](https://www.sparkpost.com/policies/tos/), [privacy policy](https://www.sparkpost.com/policies/privacy/)
  * Elastic Email: `api.elasticemail.com`. [Terms of service](https://elasticemail.com/legal/terms-of-use), [privacy policy](https://elasticemail.com/legal/privacy-policy)
  * SMTP2GO: `api.smtp2go.com`. [Terms of service](https://www.smtp2go.com/terms/), [privacy policy](https://www.smtp2go.com/privacy/)
  * Resend: `api.resend.com`. [Terms of service](https://resend.com/legal/terms-of-service), [privacy policy](https://resend.com/legal/privacy-policy)
  * Gmail (`smtp.gmail.com`) and Microsoft 365 (`smtp.office365.com`) when you choose those SMTP presets, under the terms of Google and Microsoft.
* **Amazon SNS (optional, only with the Amazon SES option).** If you point an SNS topic at the bounce URL shown in Settings, UfirstMail receives bounce and complaint notices. To check a notice is genuine it downloads Amazon's signing certificate from the `sns.*.amazonaws.com` address named in the notice (the address must be a valid Amazon SNS host over HTTPS), and it opens the subscription confirmation link in the first notice. No subscriber data is sent.

= Privacy =
UfirstMail stores, in your own database, each subscriber's email address, name, the lists and tags they belong to, the IP address and time of sign-up, a record of their consent, and counts of emails opened and links clicked. When open tracking is on, emails contain a one-pixel image served from your site. When click tracking is on, links go through your site before redirecting. Both can be switched off in Settings. An email log keeps the recipient, subject and result of each email the plugin sends, and by default of WordPress's own emails when they go through a connection set up here (you can switch that off), and is cleared after the number of days you choose (90 by default). The plugin adds suggested wording to your site's privacy policy and supports the WordPress personal data export and erase tools.

== Installation ==

1. In your dashboard go to **Plugins → Add New**, search for **UfirstMail**, then click **Install Now** and **Activate**. (Or upload the `ufirstmail` folder to `/wp-content/plugins/`.)
2. Open **UfirstMail → Settings**. Enter your company name and postal address, then add your SMTP or Amazon SES details and use **Save and test**.
3. Put your signup form on a page with `[ufmail_form id="1"]`, or import your existing contacts from **Contacts → Import**.
4. Go to **Campaigns → New campaign**, write your first email, send yourself a test, then send or schedule it.

== Frequently Asked Questions ==

= How do I send a newsletter from WordPress? =
Install UfirstMail, add your sender details and an SMTP service or Amazon SES under **Settings**, put the signup form on a page, then go to **Campaigns → New campaign**, write your email, send yourself a test and send or schedule it.

= Is UfirstMail really free? =
Yes. Every feature described here is included, with no subscriber limits and no upgrade nag. You pay only for the email service that delivers your messages, and many of them have a generous free tier.

= Do I need a separate email service? =
You need a way to deliver email. UfirstMail connects to the service you already use. Without one it falls back to your site's normal WordPress mail, which many hosts restrict, so a proper email service is strongly recommended.

= Which email services can I use? =
Amazon SES (API or SMTP), Mailgun, SendGrid, Brevo, Postmark, SparkPost, Elastic Email, SMTP2GO and Resend through their sending APIs, Gmail and Microsoft 365 through SMTP, and any other SMTP server. Developers can add more with the `ufmail_providers` filter.

= I already use WP Mail SMTP (or another SMTP plugin). Do I have to set everything up again? =
No. Under **Settings > SMTP**, UfirstMail lists the sending settings it finds from WP Mail SMTP, Easy WP SMTP, FluentSMTP, Post SMTP, WP SMTP (Solid Mail) and Gmail SMTP. Click **Import** to copy one into a new connection, then send a test email. If a password cannot be read (for example it was encrypted on another site), you are asked to type it. Google, Microsoft and Zoho sign-in setups cannot be copied; for Gmail SMTP, UfirstMail fills in your Gmail address and you add an app password. The other plugin is not changed, so deactivate it yourself once UfirstMail sends correctly.

= Can I connect more than one service? =
Yes. Save as many connections as you like and choose one as the default. Each campaign can be sent with a different connection, and you can pick a spare that is tried when the default cannot send because of a problem with the service.

= Can I send with Amazon SES? =
Yes, through the Amazon SES API (an access key) or through its SMTP interface. Choose your region and enter your credentials. UfirstMail also reads SES bounce and complaint notices through Amazon SNS, so people who bounce or complain are not emailed again.

= Can I move my existing subscribers over? =
Yes. Export a CSV from your current tool and import it from **Contacts → Import**. You map the columns, choose to import people as subscribed or to ask them to confirm first, and you confirm they agreed to hear from you.

= Can I set up a welcome email series? =
Yes. Create a sequence that starts when someone subscribes or joins a list, add your emails with the delay you want between them, and activate it. Later emails can depend on whether the person opened or clicked an earlier one.

= Will my emails land in the inbox? =
Nobody can promise that, but UfirstMail gives you the best chance: proper unsubscribe headers, bounce and complaint handling, and a health check on your dashboard. You also need SPF, DKIM and DMARC set up for your sending domain, which your email or hosting provider can help with.

= Does it help with GDPR and email rules? =
It includes the tools: a consent record for each contact, double opt-in, an unsubscribe link and postal address in every email, personal data export and erase, and suggested privacy policy wording. Following the law still depends on how you use it, so check the rules that apply to you.

= How many subscribers can I have? =
The sender is rate-limited by design and runs inside WordPress, so it suits lists of up to tens of thousands. For much larger volumes use a dedicated sending service.

= Where is my data stored? =
In custom tables in your WordPress database (prefix `ufmail_`). Deleting the plugin keeps the data unless you tick "Delete all data when the plugin is deleted" in Settings → Advanced.

= Can I use it with my own forms or on another website? =
Yes. Use the REST API with a subscribe-only key, or paste the embed snippet from your form into any page.

= Is there a Pro version? =
Yes, as a separate plugin that needs UfirstMail. It adds A/B subject tests, smart follow-ups, behaviour segments, custom fields, events from other plugins such as WooCommerce, sales reports, a full REST API, outgoing webhooks and WP-CLI commands. Everything described on this page works without it, forever. See the "More" screen inside UfirstMail for details.

= Can I hide the Other plugins screen? =
Yes. Add `add_filter( 'ufmail_show_other_plugins', '__return_false' );` to a small plugin or your theme. It removes the Other plugins screen and the one related tip on the Forms screen. Each person can also close that tip for good with "Do not show again".

= Who can manage UfirstMail? =
Users with the `manage_options` capability (administrators). Change it with the `ufmail_capability` filter.

= Does it work with translations? =
Yes. All text uses the `ufirstmail` text domain, so it can be translated at translate.wordpress.org.

== Screenshots ==

1. The dashboard: subscribers, recent campaigns and a health check for your sending.
2. The campaign list, with status, audience and results at a glance.
3. A campaign report: opens, clicks, devices and link-by-link results.
4. Contacts, with their status, lists and tags, and search and filters.
5. Lists and saved segments for aiming each email.
6. Signup forms you can place anywhere with a shortcode.
7. Sequences: welcome series and drip emails that run by themselves.
8. Choose your email service: Amazon SES, Mailgun, SendGrid, Brevo, Postmark and more.
9. Keep several connections, pick the default and test each one.

== Changelog ==

= 1.6.0 =
* New: import your sending settings from WP Mail SMTP, Easy WP SMTP, FluentSMTP, Post SMTP, WP SMTP (Solid Mail) and Gmail SMTP under Settings > SMTP. Passwords and API keys come across too; when one cannot be read, you are asked to type it. The other plugin's settings are only read, never changed.
* New: Gmail SMTP setups become a Gmail connection with the same address; add an app password to finish.
* New for developers: add-ons can add email layouts (`ufmail_layouts`, `ufmail_layout_shell`) and extra tools on the Layouts screen and above the campaign editor.
* Fixed: a backslash in a connection password was removed when the connection was saved.

= 1.5.0 =
* New: connect the email service you already use from a picker: Amazon SES, Mailgun, SendGrid, Brevo, Postmark, SparkPost, Elastic Email, SMTP2GO and Resend through their sending APIs, Gmail and Microsoft 365 through SMTP, or any SMTP server.
* New: save several connections and choose a default. Send a campaign with a different connection, and pick a spare that is tried once when the default cannot send because of a problem with the service.
* New: WordPress's own emails can go through the default connection even when it is an API connection.
* New: test each connection with a real email, and see its last test result.
* New: bounce and complaint webhooks for Mailgun, SendGrid, Brevo, Postmark, SparkPost, SMTP2GO and Resend (Amazon SES still uses Amazon SNS).
* Changed: SMTP details you saved before become your first connection automatically. Nothing changes about how they send.
* Changed: new `ufmail_providers` filter to add a service, and `ufmail_send_via_{service}` to send through it.

= 1.4.0 =
* New: UfirstMail is now a public plugin on WordPress.org, with a new name and logo. Everything it stores or registers now starts with `ufmail_`, and every screen, message and email is translatable.
* New: sequences (formerly Automations). Each email can have a time of day and weekdays-only sending, and can depend on what the person did with an earlier email (opened, did not open, clicked, did not click). Sequences can stop early when someone gets a tag, joins a list, clicks a link or becomes a customer.
* New: "Add people now" starts a sequence for people already on a list, tag or segment. A People table with Stop and Send next now, per-email results, and test sends of each email.
* New: from a campaign's report, send it again with one click to the people who did not open it.
* New: a plain "UfirstMail Pro" page and one dismissible hint on the dashboard describing the optional Pro plugin. Nothing in UfirstMail is locked, limited or time-limited.
* New: documented hooks so add-ons can extend screens, audiences, delivery, forms and the API. Sequences can be started by events from other plugins, keep facts about the event for use in the emails, let a person go through a sequence again for a new event, and be stopped by an event.
* Changed: a shorter menu across the top of UfirstMail (the most used screens, plus the one you are on); the side menu still lists every screen.
* Changed: the database is now version 1.4 and upgrades itself. Existing contacts, campaigns and sequences keep working as before.
* Changed: the integration that only applied to UfirstDEV's own partner programme was removed.
* Fixed: unknown audience rules are no longer ignored silently, which could have widened an audience. A campaign that uses one now stays on hold until you fix it.
* Fixed: a merge tag with its own fallback, such as `{{order_total|your order}}`, now uses the fallback when the email has no such value, instead of being sent as written.

= 1.3.0 =
* Fixed: a person can no longer be queued twice for the same campaign. A unique key now enforces it in the database, and upgrading removes any duplicate rows (keeping the sent one with the most engagement).
* Fixed: two requests starting the same campaign, or adding the same new subscriber, at the same moment can no longer double up or fail.
* Added: frequency limit (Settings → Sending) that skips people who already got another campaign in the last N hours, with a per-campaign override. The editor shows how many will be skipped and the report shows how many were.
* Added: warnings before sending when a campaign with the same subject recently went to the same people.

= 1.2.0 =
* Added: extension points for other plugins: functions to add and update contacts, and filters for audience conditions, sequence triggers, merge tags and pickers.

= 1.1.0 =
* Added: Amazon SES provider with region, send-rate limit, configuration set and SNS bounce and complaint notices.
* Added: a REST API with API keys for subscribing people, and an embeddable signup form for other websites.
* Added: when a provider says "slow down" (Amazon SES throttling), the batch pauses and carries on instead of counting failures.
* Fixed: saving a form without a double opt-in setting raised a PHP warning.

= 1.0.0 =
* First release: SMTP sending, contacts, lists and tags, signup forms with double opt-in, campaigns with scheduling, open and click tracking, and reports.

== Upgrade Notice ==

= 1.6.0 =
Switching from another SMTP plugin? Import its settings in one click under Settings > SMTP.

= 1.5.0 =
New sending connections: choose Mailgun, SendGrid, Brevo, Postmark, SparkPost, Elastic Email, SMTP2GO, Resend or Amazon SES by API, keep several and pick a default. Your current SMTP setup carries over.

= 1.4.0 =
First public release with sequences, one-click resend to people who did not open, and full translation support. The database upgrades itself.
