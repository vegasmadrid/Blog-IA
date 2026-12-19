=== Approvia – AI Blog Posts with Email Approval ===
Contributors: vegasmadrid
Tags: ai, auto post, content generator, seo, blog
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A daily SEO blog post written by the AI you choose (free options included), with a featured image, sent to your inbox. One click to publish.

== Description ==

**Approvia writes a blog post for you every day and emails it to you for approval. Nothing is published until you click "Approve and publish".**

Most AI writers either publish without asking or make you copy and paste. Approvia sits in the middle: it does the work on autopilot, but you stay in control from your inbox.

= How it works =

1. Every day, at the time you choose, Approvia picks a subject for your niche and asks the AI to write a complete, SEO-optimised post.
2. It adds a featured image: generated with AI or a real free stock photo.
3. It saves the post as "Pending review" and emails you a preview with three buttons: **Approve and publish**, **Edit in WordPress** and **Discard**.
4. One click and the post is live. Approval links are single-use, expire, and ask for confirmation, so email scanners can never publish anything by mistake.

= Free to run =

You can run Approvia without paying for anything:

* **Text**: the AI already connected to your site in **Settings > Connectors** (WordPress 7.0+), Google Gemini (free tier), Groq (free tier) or OpenRouter free models. Mistral, DeepSeek, OpenAI and Anthropic Claude are also supported if you prefer them.
* **Images**: free AI images with Cloudflare Workers AI (FLUX.1 schnell, Leonardo Lucid Origin or Phoenix; 10,000 free "neurons" a day), or free stock photos from Pixabay, Openverse or Pexels with automatic author credit when required. Google Gemini images are available too (paid).
* If the AI image fails (for example, the daily free quota runs out), Approvia can fall back to a free stock photo automatically.

= Set up in two minutes =

Click **"Save and fill in from my website"** and the AI reads your homepage and main pages, then fills in your niche, audience, subjects, keywords, tone, language, writing instructions and image style. Review, adjust, save. Done. You can undo it with one click.

= Real SEO, not just text =

Each post includes:

* SEO title, meta description, slug and focus keyword, saved to **Yoast SEO**, **Rank Math** or **SEOPress** (or output by Approvia itself if you use none).
* Clean H2/H3 structure, short paragraphs, lists and an optional FAQ section.
* 1 to 3 internal links to your existing posts.
* Category and tags (the AI can create a new category if none fits, or you can turn that off).
* Featured image saved to the Media Library with an SEO file name, title, caption and alt text.
* Instructions not to invent facts, statistics, quotes or URLs.

= More features =

* Writes in any language. The interface is in English and Spanish.
* Up to 5 posts a day, with your own list of subjects (in order, at random, or as general areas for the AI to choose from).
* "Generate now" button with an optional specific subject.
* "Save and test connection" and "Save and test image" buttons.
* History log and list of the latest generated posts, with "Resend email".
* API keys are never printed in the page source. You can also define them as constants in `wp-config.php`.
* Developer hooks: `approvia_text_providers`, `approvia_system_prompt`, `approvia_article_prompt`, `approvia_article_data`, `approvia_post_generated` and `approvia_post_approved`.

= Requirements =

* WP-Cron must run (it does by default when your site gets visits; on low-traffic sites set up a real server cron).
* Your site must be able to send email (an SMTP plugin is recommended).
* An API key from at least one AI provider (several are free).

== External services ==

Approvia connects to third-party services to write posts and find or create images. Nothing is sent until you add the corresponding API key (or turn on Openverse) and a post is generated, a test button is clicked or the "fill in from my website" button is used. No data about your visitors is ever sent.

= AI text providers (only the one you choose) =

If you choose "WordPress AI (Settings > Connectors)", Approvia uses the WordPress AI Client and the data goes to the provider you connected in WordPress, under that provider's terms.

When a post is generated, Approvia sends the AI provider a prompt with your site name and URL, your blog settings (niche, audience, subjects, keywords, tone, language and instructions), the titles of recent generated posts and the titles and URLs of some published posts (for internal links). When you click "Save and fill in from my website", it also sends the public text of your homepage, its main internal pages and your published pages and posts. Your API key is sent to authenticate.

* **Google Gemini API** (Google LLC): [Terms](https://ai.google.dev/gemini-api/terms), [Privacy policy](https://policies.google.com/privacy).
* **Groq** (Groq, Inc.): [Terms](https://groq.com/terms-of-use/), [Privacy policy](https://groq.com/privacy-policy/).
* **Mistral AI** (Mistral AI SAS): [Terms](https://mistral.ai/terms/), [Privacy policy](https://mistral.ai/terms/#privacy-policy).
* **OpenRouter** (OpenRouter, Inc.): [Terms](https://openrouter.ai/terms), [Privacy policy](https://openrouter.ai/privacy).
* **DeepSeek** (Hangzhou DeepSeek Artificial Intelligence Co., Ltd.): [Terms](https://cdn.deepseek.com/policies/en-US/deepseek-open-platform-terms-of-service.html), [Privacy policy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html).
* **OpenAI API** (OpenAI, L.L.C.): [Terms](https://openai.com/policies/business-terms/), [Privacy policy](https://openai.com/policies/privacy-policy/).
* **Anthropic Claude API** (Anthropic, PBC): [Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy policy](https://www.anthropic.com/legal/privacy).

= AI images (only if you choose an AI image source) =

Approvia sends an English description of the image to create (written by the AI from the article) and your style instructions.

* **Cloudflare Workers AI** (Cloudflare, Inc.), endpoint `api.cloudflare.com`, with your account ID and API token: [Terms](https://www.cloudflare.com/website-terms/), [Developer platform terms](https://www.cloudflare.com/service-specific-terms-developer-platform/), [Privacy policy](https://www.cloudflare.com/privacypolicy/).
* **Google Gemini API** image models (Google LLC), endpoint `generativelanguage.googleapis.com`: [Terms](https://ai.google.dev/gemini-api/terms), [Privacy policy](https://policies.google.com/privacy).

= Free stock photos (only the libraries you set up) =

Approvia sends a 2-4 word English search query (for example "children reading classroom") and then downloads the chosen photo into your Media Library.

* **Pixabay** (Pixabay GmbH), with your API key: [Terms](https://pixabay.com/service/terms/), [Privacy policy](https://pixabay.com/service/privacy/).
* **Openverse** (WordPress.org), no key, only images under licenses that allow commercial use and modification: [Terms](https://docs.openverse.org/terms_of_service.html), [Privacy policy](https://wordpress.org/about/privacy/).
* **Pexels** (Pexels GmbH), with your API key: [Terms](https://www.pexels.com/terms-of-service/), [Privacy policy](https://www.pexels.com/privacy-policy/).

== Installation ==

1. Install Approvia from **Plugins > Add New** (or upload the zip) and activate it.
2. Go to **Settings > Approvia**.
3. In **1. AI that writes the posts**, choose a provider, paste its API key and click **Save and test connection**.
4. In **2. Featured image**, choose where images come from (Cloudflare for free AI images, or free stock photos) and click **Save and test image**.
5. In **3. Content**, click **Save and fill in from my website**, then review the suggestions.
6. In **4. Schedule and review**, turn on daily generation, choose the time and the email that receives the posts. Save.
7. Click **Generate a post now** to receive your first post in a minute or two.

== Frequently Asked Questions ==

= Is it really free? =

The plugin is free. The AI services have their own plans: Google Gemini, Groq and OpenRouter free models have free tiers for text, and Cloudflare Workers AI gives 10,000 free "neurons" a day (about 100 FLUX.1 schnell images). Free stock photos from Pixabay and Openverse are free. Prices and limits change often, so check them when you create each key.

= Will it publish anything without my approval? =

No. Generated posts are saved as "Pending review" (or "Draft") and only go live when you click "Approve and publish" in the email and confirm, or when you publish them yourself.

= What if I don't get the emails? =

Check that your site can send email (we recommend an SMTP plugin) and look in your spam folder. The "Latest generated posts" list has a "Resend email" button, and the "Log" shows whether each email was sent.

= Posts are not generated at the scheduled time =

Approvia uses WP-Cron, which runs when someone visits your site. On sites with little traffic, or if `DISABLE_WP_CRON` is set, add a real cron job on your server that calls `wp-cron.php` every few minutes.

= Which language does it write in? =

Any language the AI model supports. Set it in "3. Content" (the "fill in from my website" button detects it).

= Where are my API keys stored? =

In the WordPress options table, like other plugins. They are never printed in the page source. For extra safety, define them in `wp-config.php`, for example `define( 'APPROVIA_GEMINI_API_KEY', '...' );`, `APPROVIA_GROQ_API_KEY`, `APPROVIA_MISTRAL_API_KEY`, `APPROVIA_OPENROUTER_API_KEY`, `APPROVIA_DEEPSEEK_API_KEY`, `APPROVIA_OPENAI_API_KEY`, `APPROVIA_ANTHROPIC_API_KEY`, `APPROVIA_CLOUDFLARE_ACCOUNT_ID`, `APPROVIA_CLOUDFLARE_API_TOKEN`, `APPROVIA_PIXABAY_API_KEY` or `APPROVIA_PEXELS_API_KEY`.

= Can I use the images commercially? =

AI images are generated for you under the terms of the AI provider. Stock photos come from libraries that allow commercial use: Pixabay and Pexels photos do not require attribution, and Openverse photos are restricted to Creative Commons licenses that allow commercial use and modification, with the required credit added automatically.

= I used "Blog con IA" / "Blog IA con Gemini". How do I switch? =

Install and activate Approvia: it imports your settings, history and pending approval links automatically. Then deactivate the old plugin.

== Screenshots ==

1. Summary and step 1: choose the AI that writes your posts (free options included).
2. Step 2: featured image from free AI images (Cloudflare), Gemini or free stock photos, with automatic fallback.
3. Step 3: content settings filled in automatically by reading your website.
4. Step 4: schedule and review settings, plus SEO options.
5. The review email with a preview, SEO data and the Approve and publish button.
6. One-click confirmation page after clicking "Approve and publish".

== Changelog ==

= 1.0.0 =
* First public release on WordPress.org (formerly "Blog con IA").
* Interface in English with a complete Spanish translation.
* WordPress AI (Connectors) plus seven text AI providers, free AI images with Cloudflare Workers AI, free stock photos from Pixabay, Openverse and Pexels.
* "Save and test" buttons that save the settings before testing.
* Automatic import of settings from "Blog con IA" / "Blog IA con Gemini".
* Developer hooks for prompts, article data, generated and approved posts.

== Upgrade Notice ==

= 1.0.0 =
First public release. If you used "Blog con IA", your settings are imported automatically; deactivate the old plugin afterwards.
