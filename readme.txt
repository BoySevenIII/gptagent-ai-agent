=== gptagent.ai — AI Chatbot & Voice Assistant for WooCommerce ===
Contributors: gptagentai
Tags: woocommerce, chatbot, ai chatbot, voice assistant, live chat
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.5.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your site to the gptagent.ai service (account required, 14-day free plan). AI chat and voice agent for WooCommerce and WordPress.

== Description ==

This plugin connects your WordPress site to the gptagent.ai service. You need a gptagent account: the Free plan gives 14 days with Pro plan features, no card required. The plugin adds the chat widget to your site pages and a settings page to WordPress. The AI agent, the voice conversations, the console where you teach the agent and the answers from your team run in the gptagent service. Without the site key from your gptagent account, the widget does not appear on the site.

gptagent.ai is an AI chatbot and voice assistant for your WooCommerce store or WordPress site. It answers your customers in a chat on your site, by text and by voice. It tells a shopper the status of a WooCommerce order and answers questions about your products, prices and stock. When it does not know the answer, it asks your team and does not make one up.

= For WooCommerce stores =

* **Order status.** A shopper writes the order number and the email or phone of the order. The agent tells the order status and the tracking number, if the order has one. Without a matching email or phone, the agent does not show the order. The agent only reads orders: it does not change or cancel them. For now the gptagent team connects the orders of your store: ask us after you sign up.
* **Products, prices and stock.** In the gptagent console, you load your product catalog from your store address or from a CSV file. The agent answers which products you have, what they cost and whether they are in stock.
* **The product the visitor looks at.** With a switch on, the agent knows the product on the page and the number of items in the cart (see "What the agent knows about the site").
* **The cart by voice.** In a voice conversation in the widget, the agent can put a product in the shopper's cart and open the cart. First it says the product and the price and asks "Add it?". The product goes to the cart only after the shopper says yes. The shopper can ask to change the quantity or remove a product. On "go to the cart", the agent says the total and opens the cart page. The shopper pays by themselves. Turn it on in the gptagent console, in the widget settings: "The agent can build the cart by voice". It is off by default and needs plugin version 1.5.0 or later.
* **Customer reviews.** The agent quotes the reviews published in your store word for word, with a link to the product. By voice, it retells a review in one sentence. When a product has no reviews, the agent says so. You can turn this off in the catalog section of the gptagent console.
* **A person when needed.** When a shopper asks for a person, the agent passes the question to your team and gives the answer in the same chat. When nobody is available, it can take a request with the name, contact and question.

= What the widget does =

* In the widget, a visitor writes a message or talks to the agent by voice.
* When the agent does not know the answer, it does not make one up. It asks your team. Your team member sees the question and the conversation history and answers in the gptagent console or in Telegram. The agent gives the answer to the visitor in the same conversation.
* The agent speaks and writes Russian, Ukrainian, English, Spanish, Polish and Turkish.
* You can style the widget for your brand: colors, font, texts, title. The widget has no "Powered by gptagent" label.
* Before a voice conversation, the widget shows a notice about recording and a link to your company privacy policy.
* gptagent checks the agent's answers against the agent's rules before a new agent version goes live and after every conversation. First a specialized evaluation model checks the answer. When it is not sure, a large language model checks the answer and makes the final decision. You do not need to set anything.

The plugin settings page is a normal WordPress settings page (Settings → gptagent). You set:

* the site key (required; without it the widget is not added);
* the widget position (bottom right or bottom left, or as set in the gptagent console);
* the widget language (or the same language as the site page);
* what the agent knows about the site: separate switches, all off on a new site (see below);
* agent actions on the site (optional, WordPress 6.9 or later; see below);
* the visitor verification secret (optional; see below);
* instructions for this site (optional; see below).

= What the agent knows about the site =

Each kind of data goes to the agent only when you turn on its switch on Settings → gptagent:

* **Which logged-in user writes** (visitor verification; see below).
* **Which page the visitor is on.** The plugin tells the widget the page type: page, post, product, category, cart, checkout or other. On a WooCommerce product page it adds the product name and SKU; when the visitor's cart is not empty, the number of items in it. The widget adds the page address and title itself. So the agent can answer "is this one in stock?" without asking which product.
* **Instructions for this site** (see below).

A site that already used visitor verification or instructions before version 1.3.0 keeps them on after the update.

= Logged-in users: the agent knows who writes =

If your site has user accounts (a shop, a course, a members area), you can turn on visitor verification. Then, for a user who is logged in to WordPress, the plugin tells the widget the user's account ID and email together with a signature. The gptagent service checks the signature and links the conversation to this user. The user sees the same conversation on any device, and your team sees who wrote.

The plugin makes the signature on your WordPress server with the secret you enter on Settings → gptagent. The secret itself never goes to the site pages. Guests and sites without the secret work as before: an anonymous chat.

= Instructions for this site =

On Settings → gptagent you can write instructions for the agent: what is special about this site, which offers to mention, what to ask visitors (up to 4000 characters). gptagent adds the text to the agent as a separate block.

A change does not go live at once. gptagent checks it and starts it as a Challenger in an A/B test, so your main agent version does not change until the new one proves itself. The status line shows where the change is: in the queue, being checked, published, or did not pass the check (with the reason). Save an empty field to remove the instructions. This needs the visitor verification secret: gptagent uses it to check that the request comes from your site.

= Agent actions on the site =

With WordPress 6.9 or later, the agent can do things on your site during a chat. The plugin adds two actions:

* **Save a request from a visitor**: the name, phone or email and the message. The request appears in WordPress under "Chat requests", and the site administrator gets an email.
* **Save a booking request**: the name, contact, wanted date and time and a comment. It appears under "Chat bookings", and the site administrator gets an email. It is a request, not a confirmed time: you confirm the booking yourself.

The list on Settings → gptagent also shows actions that other plugins add through the WordPress Abilities API. Actions that can change or delete data are marked with a warning. The switch "Let the agent run actions on the site" and every action are off by default: turn on only the actions you need. You can turn on up to 30 actions.

This needs the site key and the visitor verification secret. gptagent signs every call to your site with the secret, and the plugin refuses a call with a wrong or old signature, a repeated call, a call to an action that is off and a call with wrong data. On WordPress older than 6.9 the section says that it needs WordPress 6.9, and the rest of the plugin works as before.

You need a gptagent account. Create one at [gptagent.ai](https://gptagent.ai/?utm_source=wordpress&utm_medium=plugin). The Free plan gives 14 days with Pro plan features, no card required.

= Source code =

The plugin is free software under GPLv2 or later. Its source code is on GitHub: https://github.com/BoySevenIII/gptagent-ai-agent

== External services ==

This plugin connects your site to the gptagent service, operated by UPSCLD LLP (London, England). The service is needed to show the chat widget and to run the conversations with the AI agent.

The data goes from the visitor's browser, and in one case from your WordPress server:

* **On every page of the site where the widget is active** (only when a site key is set): the browser loads the widget script `https://widget.gptagent.ai/widget.js` and the widget settings from `https://widget.gptagent.ai`. The request carries the site key and, as with any web request, the visitor's IP address, browser user agent and the address of the site.
* **When the visitor starts a conversation** (sends the first message or starts a voice conversation): the browser sends the message texts, the voice audio (for voice conversations), the widget language and an anonymous browser ID. The widget stores this anonymous ID and the conversation ID in the visitor's browser storage only after the visitor starts a conversation.
* **Only when you set the visitor verification secret, and only for a logged-in WordPress user**: the page also contains the user's WordPress account ID, the account email and a signature of the ID. When this user starts a conversation, the browser sends these three values to gptagent, so the conversation is linked to the user. Guests send none of them.
* **Only when you turn on "Tell the agent which page the visitor is on"**: the page also contains the page type and, on a WooCommerce product page, the product name and SKU and the number of items in the visitor's cart. When the visitor starts a conversation, the browser sends these values to gptagent together with the page address (without the query string) and the page title.
* **Only when you save or view "Instructions for this site" on Settings → gptagent** (and only when the site key and the visitor verification secret are set): your WordPress server sends a request to `https://widget.gptagent.ai/widget/wordpress/<site key>/instructions`. When you save, the request carries the instructions text and the domain of your site. Every request carries the site key and a signature made with the secret (the secret itself is not sent). Site visitors' data is not sent.

* **Only when you turn on "Let the agent run actions on the site"** (and only when the site key and the visitor verification secret are set): when you save the settings, and then once a day, your WordPress server sends a request to `https://widget.gptagent.ai/widget/wordpress/<site key>/abilities`. The request carries the domain of your site and the name, label, description and input fields of each action you turned on, with a signature made with the secret. When you turn the switch off, the plugin sends an empty list once and stops. gptagent calls your site at `/wp-json/gptagent/v1/run` to run a turned-on action, with the data the visitor agreed to give (for example the name and phone for a request).

The gptagent servers are in Germany (Hetzner data center). Conversations are processed by OpenAI and Google AI models in the USA. To check the agent's answers against its rules, gptagent also sends conversation texts and the agent's rules to the evaluation model of TypeSafe (typesafe.ai). Call recordings are kept for 1 month and then deleted; transcripts and conversation history are kept for the term of the contract.

* Terms of use: https://gptagent.ai/terms
* Privacy policy: https://gptagent.ai/privacy

== Installation ==

1. Install the plugin from the WordPress plugin directory, or upload the `gptagent-ai-agent` folder to `/wp-content/plugins/`.
2. Activate the plugin on the Plugins screen.
3. In the gptagent console, open Channels → Widget and copy the site key.
4. In WordPress, open Settings → gptagent, paste the site key and save.
5. Open your site. The chat button appears in the bottom corner of the page.

If your site sends a Content-Security-Policy header, allow `https://widget.gptagent.ai` in `script-src` and `connect-src`.

== Frequently Asked Questions ==

= Where do I get the site key? =

In the gptagent console: Channels → Widget. No account yet? Create one at [gptagent.ai](https://gptagent.ai/?utm_source=wordpress&utm_medium=plugin).

= The widget does not appear. What do I check? =

Check that the site key is saved on Settings → gptagent. Check that your site address is in the list of widget domains in the gptagent console. If you use a page cache plugin, clear its cache.

= Does the plugin slow down my site? =

The widget script loads asynchronously in the page footer, so it does not block the page from showing.

= Where do I get the visitor verification secret? =

In the gptagent console, open Channels → Widget, click "Set up" on your widget and go to the "Snippet" step. In the "Visitor verification" block, select "HMAC (user_id signature)". The console shows the secret once: click "Copy" and paste it on Settings → gptagent in WordPress. If you lose the secret, click "Issue a new secret" in the same block and enter the new secret on Settings → gptagent: the old secret stops working at once.

= After I entered the secret, logged-in users cannot start a chat. Why? =

The secret in WordPress does not match the secret of your widget in gptagent, so gptagent refuses the conversation. Copy the secret again and save it. To turn the feature off, check "Remove the secret" on Settings → gptagent and save.

= Does visitor verification work with page cache plugins? =

Yes. The plugin adds the user's ID and signature only to pages of logged-in users. Page cache plugins (WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache and others) do not cache pages for logged-in users by default. As a second guard, the plugin marks such a page as "do not cache" (the DONOTCACHEPAGE constant and no-cache HTTP headers). If your cache or CDN is set to cache pages for logged-in users too, turn that off: otherwise one user could get the page of another user.

If one gptagent widget serves several WordPress sites, use visitor verification on only one of them: user ID 5 on one site and user ID 5 on another site are different people, but gptagent sees the same ID.

= Does the agent ask the visitor before it runs an action? =

Yes. The agent asks the visitor for consent before it runs an action on your site, for example before it saves a request with the visitor's name and phone. All actions are off until you turn them on on Settings → gptagent.

= Where do I see the requests that the agent saved? =

In WordPress, under "Chat requests" and "Chat bookings" in the admin menu. The site administrator also gets each one by email. When you delete the plugin, the saved requests stay: they are your data.

= Can it tell customers their order status? =

Yes, for WooCommerce stores. In the chat, the customer gives the order number and the email or phone of the order. The agent tells the order status and the tracking number, if the order has one. When the email or phone does not match, the agent answers as if there is no such order. On a phone call, the agent finds the orders by the caller's number. The agent only reads orders and cannot change them. For now the gptagent team connects the orders of your store: ask us after you sign up.

= Does it support voice? =

Yes. In the widget, a visitor can talk to the agent by voice instead of typing. Before a voice conversation, the widget shows a notice about recording and a link to your privacy policy. The agent speaks and writes Russian, Ukrainian, English, Spanish, Polish and Turkish. The same agent can also answer phone calls on your SIP line, which you buy from your own phone provider.

= Does it work without WooCommerce? =

Yes. The plugin works on any WordPress site: a blog, a company site, a course or a members area. The agent answers from what you teach it in the gptagent console. The order status and the product on the page are used only on a WooCommerce store.

= Can the agent transfer the conversation to a live operator? =

Not in the website chat. When the agent cannot answer, it asks your team and gives the answer to the visitor in the same conversation. On phone calls over your SIP line, the agent can transfer the call to a team member whose number you wrote in the agent's instructions.

== Changelog ==

= 1.5.2 =
* The description now covers the cart by voice, customer reviews and the check of the agent's answers. No code changes.

= 1.5.1 =
* The plugin description now says at the start that the plugin connects your site to the gptagent.ai service and needs a gptagent account. No code changes.
* The description has a link to the plugin source code on GitHub.

= 1.5.0 =
* New: on WooCommerce sites the agent knows your cart and checkout pages and which product the visitor looks at, so it can take the visitor to the cart.

= 1.4.0 =
* New: agent actions on the site (WordPress 6.9 or later). The agent can save a request or a booking request from a visitor; you see them in WordPress and get them by email.
* New: you can also let the agent run actions that other plugins add through the WordPress Abilities API. Each action has its own switch; all are off by default.
* Calls from gptagent are signed with the visitor verification secret; the plugin refuses a wrong or repeated call.

= 1.3.0 =
* New: section "What the agent knows about the site" with a separate switch for each kind of data: the logged-in user, the page the visitor is on, the instructions for this site. New switches are off by default.
* New: page context. With the switch on, the agent knows the page type and, for WooCommerce, the product name, SKU and the number of items in the cart.
* Sites that used visitor verification or instructions before keep them on after the update.

= 1.2.0 =
* New: "Instructions for this site" on Settings → gptagent. The text goes to the agent as a Challenger in an A/B test; the status line shows the check and the publication.
* New: Russian translation of the plugin.

= 1.1.0 =
* New: visitor verification. With the secret set, the agent knows which logged-in WordPress user writes to it (account ID, email and an HMAC signature made on your server).
* The secret is stored separately from other settings, is not loaded on every page request, is never shown back on the settings page and is removed when the plugin is deleted.

= 1.0.0 =
* First version: settings page (site key, position, language) and the chat widget on site pages.

== Upgrade Notice ==

= 1.5.2 =
Description update only. No code changes.

= 1.5.1 =
Description update only. No code changes.

= 1.5.0 =
WooCommerce sites: the agent can take visitors to the cart and checkout.

= 1.4.0 =
Optional agent actions on your site: requests and booking requests from visitors. Nothing changes until you turn them on.

= 1.3.0 =
Separate switches for what the agent knows about your site, and optional page context. Nothing new is sent until you turn it on.

= 1.2.0 =
Optional instructions for the agent from your site. Nothing changes until you save them.

= 1.1.0 =
Optional visitor verification for logged-in users. Nothing changes until you enter the secret.

= 1.0.0 =
First version.
