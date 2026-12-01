=== PSM Cerebro: Tag Manager ===
Contributors: brodricklacyhudson
Tags: google tag manager, ga4, analytics, gtm, events
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

GA4 event tags for Google Tag Manager: download a container file with no Google setup, or build them in your own container. Never publishes.

== Description ==

PSM Cerebro gives you GA4 event tags for Google Tag Manager two ways. Download them as one container file and import it, with no Google keys and nothing sent to Google. Or press Connect Google and it builds them straight into your container: it reads what is already live first, adds only what is missing in a new workspace, and stops there, so nothing reaches your visitors until you press Publish in Tag Manager yourself.

* **Starts without Google keys.** Enter your GA4 measurement ID, pick your kind of site, and download the tags as a container file to import with Merge. Nothing is connected and nothing goes to Google.

* **Reads before it writes.** It reads the published version of your container and leaves alone whatever is already there. A second Google tag for the same ID counts every page view twice, and a second tag for the same event counts that event twice, so neither is built.
* **Cannot publish.** The Google connection asks for permission to edit containers and deliberately not to publish them. A build is a new workspace for you to review, preview and publish.
* **Picks events by the kind of site.** Six starting points made of Google's recommended events: a bit of everything, online shop, services and enquiries, content and publishing, video and audio, and downloads. Each event carries Google's own parameter names, so GA4 reports them without custom setup.
* **Warns about double counting.** Events that GA4's Enhanced Measurement already sends by itself, such as video progress and file downloads, are named before you build, and so is GA4 already loading through another plugin.
* **Shows its work first.** Show me what it would build lists every tag, trigger and variable a build would make, and sends nothing to Google.
* **Measures FAQ opens, if you want.** Tick the box and this plugin adds a small script to your pages that sends select_content when a visitor opens a question, with the question itself as the content ID. Your container gets the tag that passes it to GA4 and no code of its own.
* **Tells you the code your site sends.** A tag only listens. For each event the screen prints the exact dataLayer code your site needs to send.
* **Optional container loader.** It can place your container on every page. It stays silent when PSM SEO Site Console or Site Kit already loads one, and it never sets a consent default, so the consent tool you already run keeps that job.
* **Leaves your own tags alone.** Everything it adds is named Cerebro, with a dot, so it never collides with your tags and you can find or remove it in one place.

Connect Google signs you in through the Pods Console app, which Google has verified, so there is nothing to set up. The sign in passes through a page on planetsocialmarketing.com inside your browser and is never sent to our server. You can use an OAuth client from your own Google Cloud project instead.

== Installation ==

1. Install and activate the plugin, then open PSM Cerebro in the admin menu.
2. In card 1, enter your GA4 measurement ID, choose the kind of site, and press Download the container file. Import it in Tag Manager with Merge, as the screen shows. That is all you need.
3. To have it build straight into your container instead, open card 2, press Connect Google and approve Tag Manager, then pick your container and press Build in a new workspace. If you would rather use your own Google Cloud keys, the card lists the steps.

== Frequently Asked Questions ==

= Does it publish anything? =

No. The plugin never holds permission to publish. A build creates one new workspace in your container and stops. You review it, use Preview with your site, and publish it yourself in Tag Manager.

= Does building a tag make the event happen? =

No, and that is the most common misunderstanding about tracking. A tag waits for your site to send an event with the right name. The screen prints the code each event needs, and which events matter is a decision about your business.

= Will it change or delete my existing tags? =

No. It only creates, and only what your container does not already have. Anything it would duplicate is kept and reported instead.

= Do I need Google keys? =

No. Card 1 gives you the tags as a file to import, with no keys at all. To have it build straight into your container, press Connect Google: it signs you in through the Pods Console app, so there are no keys to make. Your own Google Cloud keys remain an option, for a connection that renews itself.

= Why did Google end my connection after a week? =

This applies to your own Google keys. Connect Google lasts about an hour each time, by design. With your own keys, your Google Cloud project is probably still in Testing, and Google ends every sign in for an app in Testing after 7 days. On the project's OAuth consent screen, press Publish app. The app is your own and unverified, so Google shows a warning when you connect: choose Advanced, then continue. The screen says Sign in expired when this happens, so you know to connect again.

= Does it work with PSM SEO Site Console? =

Yes. Both use the same tag names and shapes, so tags built by either one are recognised by the other, and the loader here stays silent when the console already loads your container.

= What does uninstalling remove? =

Its one settings row, its temporary caches and any Google sign in. A connection made with your own keys is revoked at Google first; a Connect Google sign in is simply deleted. Tags a build created stay in your container for you to keep or remove in Tag Manager.

== External services ==

This plugin talks to Google only when you set it up and press a control. It sends nothing to Planet Social Marketing's servers.

1. Google sign in, at accounts.google.com and oauth2.googleapis.com.

When you press Connect Google, your browser goes to accounts.google.com so you can approve access for our Pods Console app. Google returns an access token, valid about an hour, to planetsocialmarketing.com/pods-connect/, a page of ours that hands it to this dashboard inside your browser and never sends it to our server. The plugin then asks oauth2.googleapis.com to confirm the token was issued to Pods, and stores it encrypted until it runs out. With your own keys instead, the plugin exchanges the code Google returns for tokens at oauth2.googleapis.com, sending your OAuth client ID and secret, that code and this site's redirect address, and refreshes the access token there when it runs out. With your own keys, disconnecting or uninstalling asks oauth2.googleapis.com to revoke the token. A Connect Google sign in is deleted from your site instead, because Google would end every Pods sign in made with that account, on your other sites too; removing the Pods Console app from your Google Account cancels them all. Tokens and keys are stored encrypted on your site.

This service is provided by Google LLC. Terms: https://policies.google.com/terms . Privacy: https://policies.google.com/privacy

2. The Google Tag Manager API, at tagmanager.googleapis.com.

With your connection, the plugin asks which web containers your Google account can edit, so you can pick one by name. When you press Read what is live, it reads the published version of the chosen container and keeps only each tag's name, type, whether it is paused, and the event name and measurement ID it sends to, for one day. When you press Build in a new workspace, it creates one workspace in that container, reads it, and adds the tags, triggers and variables for the events you chose. What is sent is the container address, your GA4 measurement ID and those definitions. It never publishes a container and never changes or deletes what was already there. Show me what it would build and the container file download send nothing.

This service is provided by Google LLC. Terms: https://policies.google.com/terms . Privacy: https://policies.google.com/privacy

3. The Tag Manager container loader, from www.googletagmanager.com.

Only if you enter your container ID and turn on Load this container on every page, visitors' browsers load your container from www.googletagmanager.com, the same snippet you would otherwise paste by hand. It sends what any page with your container sends to Google. It is off by default.

This service is provided by Google LLC. Terms: https://policies.google.com/terms . Privacy: https://policies.google.com/privacy

Links on the settings screen open Google's own sites in a new tab and send nothing by themselves: the Google Cloud console at console.cloud.google.com for creating your keys, and your workspace at tagmanager.google.com after a build, under the same Google terms and privacy policy.

== Changelog ==

= 1.1.1 =
* Disconnect now deletes a Connect Google sign in from this site without asking Google to revoke it. Google ends every Pods sign in made with the same account when one is revoked, so it also signed out PSM SEO Site Console and your other sites. The sign in runs out within the hour anyway, and the card links to your Google Account for removing the app everywhere. Connections made with your own keys are still revoked.

= 1.1.0 =
* New: Connect Google with nothing to set up. Card 2 signs you in through the Pods Console app, which Google has verified, so building tags in your container no longer needs a Google Cloud project, a client ID or a secret. The sign in lasts about an hour; press Connect Google again when it runs out. Your own Google keys still work, and renew themselves.
* The sign in comes back through a page on planetsocialmarketing.com that hands it to your dashboard inside your browser and never sends it to our server. Your site checks with Google that it was made for Pods, keeps it encrypted, and deletes it when it runs out.

= 1.0.3 =
* First release. Reads what is live in your Google Tag Manager container, builds the missing GA4 event tags for your kind of site in a new workspace, and stops before publishing. Starts without Google keys: download the same tags as a container file to import with Merge. Includes a dry run, the dataLayer code each event needs, an optional FAQ open listener this plugin adds to your pages, and an optional container loader that stays silent beside another loader.
