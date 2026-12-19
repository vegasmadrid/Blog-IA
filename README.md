# Approvia – AI Blog Posts with Email Approval

WordPress plugin that writes an SEO-optimised blog post every day with the AI you choose (free options included), adds a featured image (free AI image or free stock photo) and emails it to you. One click approves and publishes it. Nothing is published without your approval.

*Plugin de WordPress que escribe cada día una entrada de blog optimizada para SEO con la IA que elijas (con opciones gratuitas), le añade una imagen destacada y te la envía por email para aprobarla con un clic. Interfaz en inglés y español.*

## Repository layout

- `approvia/` – the plugin (this folder is what goes into the zip and the WordPress.org SVN `trunk/`).
- `.wordpress-org/` – directory assets: icon, banners and screenshots (they go into the SVN `assets/` folder, not into the zip).

## Features

- Text AI: WordPress AI (Settings > Connectors, WordPress 7.0+), Google Gemini, Groq, Mistral, OpenRouter, DeepSeek, OpenAI or Anthropic Claude.
- Featured image: Cloudflare Workers AI (free), Google Gemini (paid) or free stock photos (Pixabay, Openverse, Pexels), with automatic fallback.
- "Save and fill in from my website": the AI reads your site and fills in niche, audience, subjects, keywords, tone, language and instructions.
- Review email with preview and single-use, expiring Approve / Edit / Discard links (confirmation page, so mail scanners can't publish).
- SEO title, meta description, slug, focus keyword, headings, internal links, tags and alt text, saved to Yoast SEO, Rank Math or SEOPress.
- Developer hooks: `approvia_text_providers`, `approvia_system_prompt`, `approvia_article_prompt`, `approvia_article_data`, `approvia_post_generated`, `approvia_post_approved`.

See `approvia/readme.txt` for the full description, external services and FAQ.

## Migrating from "Blog con IA" / "Blog IA con Gemini"

Install and activate Approvia: it imports the old settings, history and pending approval links automatically. Then deactivate the old plugin.

## License

GPL-2.0-or-later.
