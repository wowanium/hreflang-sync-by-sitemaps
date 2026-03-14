=== Hreflang Sync by Sitemaps ===
Contributors: vladimirrekowski
Tags: hreflang, seo, multilingual, sitemap, international seo
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate hreflang tags for multi-domain clusters by syncing URL slugs from each site’s sitemap.

== Description ==

If you manage a network of sites (different ccTLDs or country subdomains) with hundreds or thousands of pages, hreflang often becomes painful:

* manual mapping is slow
* mismatched URLs cause broken reciprocal links
* multiple plugins can output duplicates

**Hreflang Sync by Sitemaps** solves a specific, common scenario:

1) Each site has the same URL pattern (example: `/store/{slug}/`)
2) The *same slug* exists across the network (one store page per domain)
3) You want hreflang tags ONLY when the matching slug exists on the target site

The plugin:

* syncs slugs from each configured sitemap (supports `urlset` and `sitemapindex`)
* stores a cached slug list per domain
* outputs `<link rel="alternate" hreflang="…">` tags in the page `<head>`
* can add an optional `x-default`

**Important:** Do not run another hreflang plugin at the same time. Otherwise you may output duplicate tags.

== Quick start ==

1. Install and activate the plugin
2. Go to **Tools → Hreflang Sync**
3. Add your domains + hreflang codes + sitemap URLs
4. Click **Run Sync Now**
5. Open a target page and check **View Source** for `rel="alternate"`

== Frequently Asked Questions ==

= Does it work with sitemap indexes? =
Yes. It supports `sitemapindex` and will fetch nested sitemaps.

= What URL pattern does it support? =
Any path prefix you set (default is `/store/`). Example: `/casino/{slug}/`.

= Does it automatically create pages? =
No. It only outputs hreflang tags for pages that already exist.

= Can I use it for multi-language on one domain? =
This plugin is designed for multi-domain clusters. For single-domain multilingual setups, a different approach is usually better.

== Screenshots ==

1. Sync dashboard in WP Admin
2. Example hreflang check (all green)

== Changelog ==

= 1.0.2 =
* Initial release

== Русское описание ==

Плагин для сети сайтов (разные домены/страны), где страницы имеют одинаковый шаблон URL (например, `/store/{slug}/`).

Что делает:

* берёт список URL из sitemap каждого домена
* вытаскивает slug по заданному префиксу
* хранит кэш slug-ов по доменам
* добавляет hreflang-теги только тогда, когда такой slug реально найден на целевом сайте
* при необходимости добавляет `x-default`

Настройка: **Инструменты → Hreflang Sync**.
