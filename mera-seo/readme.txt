=== Mera SEO — SEO, AEO & GEO Suite ===
Contributors: vigyapanwaale
Tags: seo, schema, sitemap, llms.txt, redirects
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later

Self-hosted SEO for any WordPress site. Covers classic SEO, Answer Engine Optimization (AEO) and Generative Engine Optimization (GEO), with no subscription and no external accounts.

== Install on any site ==
1. Plugins → Add New → Upload Plugin → choose mera-seo.zip → Install → Activate.
2. Mera SEO → Settings → Business / Schema: fill in the name, description, logo, address and profile links.
3. If Rank Math / Yoast / AIOSEO / SEOPress / The SEO Framework is installed: Mera SEO → Settings → Tools → Import, check a few pages, then deactivate the old plugin. Until you deactivate it, Mera SEO prints no tags, so nothing is duplicated.
4. Settings → Permalinks → Save once. Then submit /sitemap_index.xml in Google Search Console and Bing Webmaster Tools.

== Features ==
SEO
* SEO title and meta description per post, page, custom post type and taxonomy term, with title templates and variables
* Live SEO score: focus keyword, density, title/description length, URL, headings, links, image alt text, readability
* Google-style SERP preview, plus a score panel in the block editor sidebar
* Canonical, robots meta (noindex/nofollow, max-image-preview:large), rel prev/next
* Open Graph and X/Twitter cards with a default share image
* Search Console, Bing, Yandex and Pinterest verification
* XML sitemaps (posts, pages, CPTs, taxonomies, authors) with images, including images used in Elementor layouts
* Redirect manager (301/302/307/308/410/451, regex, CSV export) with hit counts
* Automatic 301 when you change a published URL
* 404 monitor with one-click redirect
* Attachment-page redirects, automatic image alt text
* Breadcrumbs: [vwseo_breadcrumbs] or vwseo_breadcrumbs() in themes
* IndexNow pings on publish/update/delete (Bing, Yandex, Seznam, Naver)

AEO and GEO
* Quick answer box ([vwseo_answer]), marked speakable for voice assistants
* FAQ builder ([vwseo_faq]) with valid FAQPage schema
* AEO/GEO score: answer quality, FAQs, question headings, definitions, lists/tables, statistics, sources, chunkable paragraphs, freshness
* One connected schema @graph per page: Organization / LocalBusiness / ProfessionalService / Person, WebSite with SearchAction, WebPage, Article / BlogPosting / NewsArticle, Service, author Person (E-E-A-T fields on user profiles), BreadcrumbList, ImageObject, custom JSON-LD
* /llms.txt and /llms-full.txt generated from your content
* robots.txt manager with allow/block controls for 16 AI crawlers (GPTBot, ClaudeBot, PerplexityBot, Google-Extended…)

== Shortcodes ==
[vwseo_answer]  [vwseo_answer label="TL;DR"]
[vwseo_faq]  [vwseo_faq title="Questions" heading="h3"]
[vwseo_breadcrumbs]
All shortcodes accept id="123" to show another post's data. They work in Gutenberg, Elementor, Divi, Beaver Builder, WPBakery, Bricks and classic themes.

== Developer filters ==
vwseo_schema_graph, vwseo_breadcrumbs, vwseo_llms_txt, vwseo_conflict; action vwseo_head.

== Uninstall ==
Deleting the plugin removes its settings and the 404 log. Post SEO data and redirects are kept on purpose. To remove everything, add define('VWSEO_REMOVE_ALL_DATA', true); to wp-config.php before deleting.
