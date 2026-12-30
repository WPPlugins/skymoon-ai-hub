=== Skymoon AI Hub – Chatbot & Lead Capture ===
Contributors: skymooninfotech
Tags: chatbot, ai chatbot, ai agent, lead generation, customer support
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Answer visitor questions from your own site content, with or without AI, and capture leads. No coding needed.

== Description ==

Skymoon AI Hub adds a chat button to your website. Visitors ask a question and get an answer from your own FAQs, pages and posts.

* Works without any account or API key: it searches your content and links to the matching page
* Optional AI answers using your own Google Gemini key
* Choose the AI's role (customer support, sales or receptionist) and tone, and add business notes it can answer from
* Falls back to search if the AI is slow, unavailable or over your daily limit
* Lead form with consent checkbox, lead list and email alerts
* Dashboard with question counts and latest leads
* Optional conversation history with automatic deletion; turn unanswered questions into FAQs
* Lead status and CSV export
* Different greetings on different pages, with a live appearance preview
* Customise the look: light, dark or automatic theme, your logo, button style, icon, size and position, corner shape, and wording
* Choose the devices and pages where the chat shows
* Optional free website audit: visitors enter their site, see a score, and leave their details to get the full report
* Starter packs for clinics, law firms and home services: ready wording and draft FAQs, a notice under the chat and an optional urgent-medical safety message
* Smart setup: one click reads your own pages and finds your phone, email, opening hours and address, turns questions already on your site into FAQs for you to approve (optionally drafts more with your own Gemini key), picks the kind of business, and matches your theme colour
* Guided setup
* Choose which content is used, and leave out individual pages
* Works with WordPress personal data export and erase tools

Search matches words, not meaning, and is designed for English. AI answers can be wrong.

== Installation ==

1. In your dashboard go to Plugins, then Add New, and install the plugin.
2. Activate it.
3. Open AI Hub, then Setup, and click Scan my website. Check what it found, then go live. The chat appears on your website when you finish.
4. Optional: open AI Hub, then Starter packs, to start from wording written for clinics, law firms or home services.
5. Optional: open AI Hub, then FAQs, and add the questions customers ask most. FAQs are answered first.

== Screenshots ==

1. The chat answers from your own pages and links to the source.
2. Smart setup reads your website and fills in contact details, opening hours and FAQs for you to approve.
3. The dashboard shows questions, answers, new leads and the latest enquiries.
4. Change colours and wording with a live preview.
5. Conversations lists what the chat could not answer. Turn each into a FAQ in one click.
6. The optional free website audit shows a score, then the full report after the visitor leaves their details.
7. Starter packs for clinics, law firms and home services.
8. Leads with status, email alert and CSV export.

== Frequently Asked Questions ==

= Do I need an API key? =

No. Without one, visitors get search answers from your content.

= What does AI cost? =

The plugin is free. If you turn on AI, Google bills your Gemini account according to its own pricing. Set a daily limit in the plugin and a budget alert with Google.

= Which content is used? =

Published content without a password, from the content types you select, plus your FAQs. If you use a membership or access control plugin, published pages it restricts are not detected automatically: tick "Never use this in chat answers" on those pages. Developers can use the `skyaih_can_use_post` filter.

= Is my data deleted when I remove the plugin? =

Settings, the API key, daily counts and saved conversations are. Leads and FAQs are kept unless you choose to delete them under General.

= My site uses Cloudflare. =

Select Cloudflare under General so each visitor is limited separately.

= Are visitor conversations saved? =

Only if you turn it on under General. Visitors are then told in the chat, email addresses and phone numbers in their questions are hidden, and entries are deleted after 7, 30 or 90 days. Daily question counts, with no text, are always kept for the dashboard. Names and other details a visitor types cannot be detected, so mention saved chats in your privacy policy.

== External services ==

This plugin contacts an external service only if you turn on AI answers (and save a key) or the website audit. With AI answers on, it sends the visitor's question and matching text from your published pages and FAQs to the Google Gemini API (generativelanguage.googleapis.com) each time an AI answer is needed. If you fill in "About your business", that text is sent with AI questions too. Details entered in the lead form are not sent, but anything a visitor types as a question is. If you tick "Also let AI draft extra answers" during Smart setup, it also sends the text of up to about 9,000 characters of your published pages to Gemini once, to draft FAQs for you to review. This only happens when you tick that box.

If you turn on the free website audit, your server opens the web address a visitor enters, and the audit sends that address to Google PageSpeed Insights (www.googleapis.com/pagespeedonline) when the speed score option is on and you have saved your own free Google key. Nothing else about the visitor is sent.

Google PageSpeed Insights terms: https://developers.google.com/speed/docs/insights/v5/about
Google Gemini API terms: https://ai.google.dev/gemini-api/terms
Google privacy policy: https://policies.google.com/privacy

== Changelog ==

= 1.0.0 =
* First public release.
* Assistant role, tone and business notes for AI answers.
* More appearance options and a redesigned admin area.
* Optional "Powered by Skymoon Infotech" link under the chat, off by default.
* A short guided tour for new users, repeatable from the sidebar.
* Optional AI-drafted FAQs during Smart setup, shown unticked for you to review.

= 0.9.0 =
* Smart setup: scans your published content for contact details, opening hours, address and questions you already answer, then lets you review and publish them as FAQs.
* Guesses your kind of business and your theme colour. Nothing leaves your website.

= 0.8.0 =
* Starter packs for clinics, law firms and home-service businesses.
* New optional notice under the chat and optional urgent-medical safety message.

= 0.7.0 =
* New optional free website audit in the chat (SEO, content and speed checks, with an optional Google mobile speed score using your own free key) that captures a lead.
* Search now needs more than half of the question's words to match, so loosely related pages are no longer offered as answers.

= 0.6.0 =
* Dashboard, optional conversation history with automatic deletion, unanswered questions that become FAQs, lead status and CSV export, page greetings.

= 0.5.0 =
* Redesigned chat window: header, suggested questions, greeting pop-up, typing indicator, formatted answers, chat history, retry, larger view and full screen on phones.
* New settings for a second color, suggested questions and the greeting pop-up.
* New admin screens: General, Appearance with live preview, AI answers and a restyled setup.

= 0.4.0 =
* Pre-release: search and AI answers, FAQs, leads, setup, privacy controls.
