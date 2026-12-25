=== SmokyLinks – Internal Link Suggestions ===
Contributors: smokysystems
Tags: internal links, internal linking, seo, orphan pages, link suggestions
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Get internal link suggestions while you write, add them with one click, and find the pages on your site that have no internal links pointing to them.

== Description ==

Good internal linking helps visitors and search engines find your content. SmokyLinks makes it quick: while you write in the block editor it looks through your other posts and pages and shows where you can link to them. One click turns the text into a link.

It also shows which pages are orphans, meaning no other page links to them, so you know where to add links.

**Features**

* Link suggestions in the block editor sidebar and in the classic editor, based on page titles and the focus keyword from Rank Math or Yoast SEO
* One-click “Add link” that wraps the matching text in your paragraph
* Pages with no internal links pointing to them are suggested first
* Link report: every page with the number of internal links in and out, sortable, with an “Orphan pages” filter
* Works with posts, pages and any public custom post type you choose
* No external services, no account, no tracking. Everything runs on your own site.
* Fast: the link index is stored in one small database table and updated when you save a post

== Installation ==

1. Upload the plugin to `/wp-content/plugins/` or install it from the Plugins screen.
2. Activate it.
3. Go to SmokyLinks → Link report and click “Scan all pages” once to build the link index.
4. Open any post and use the “Internal link suggestions” panel in the editor sidebar.

== Frequently Asked Questions ==

= Does it work with the classic editor? =

Yes. In the classic editor (including WooCommerce product descriptions) the suggestions appear in a box in the sidebar and work in both the Visual and Text tabs.

= Does it work with Elementor, Divi and other page builders? =

The link report counts links from Elementor pages and from builders that store their content in the normal post content, such as Divi. Link suggestions and one-click linking work in the block editor and the classic editor, not inside page builder canvases.

= Does it work in languages other than English? =

Yes. Matching works with any language and any alphabet. Title phrases are trimmed with a stop word list for English, Spanish, Portuguese, French, German, Italian, Dutch and Turkish, chosen by your site language. You can change the list with the `smokylinks_stopwords` filter.

= Does it work on multilingual sites? =

Yes. With WPML or Polylang, suggestions only come from posts in the same language as the post you are editing, and the stop word list follows that language.

= Does it send my content anywhere? =

No. All matching happens on your own server.

= How does it pick suggestions? =

It looks for the titles of your other published posts, and parts of those titles, in the text you are writing. If you use Rank Math or Yoast SEO, the focus keyword of a post is also used as a match. Text that is already a link is skipped.

= What is an orphan page? =

A published page that no other page on your site links to.

= Will it change my existing links? =

No. It only adds a link when you click “Add link”.

= What happens when I delete the plugin? =

Its settings and its database table are removed. Links you added stay in your content.

== Changelog ==

= 0.2.2 =
* 15 more languages, 98 in total. New: Afrikaans, Welsh, Esperanto, West Frisian, Javanese, Occitan, Kurdish (Kurmanji), Kyrgyz, Tatar, Cebuano, Gujarati, Marathi, Telugu, Kannada and Malayalam.

= 0.2.1 =
* 20 more languages, among them Azerbaijani, Persian, Urdu, Bengali, Thai and Swahili: 83 in total.

= 0.2.0 =
* The plugin speaks 63 languages and follows the language of WordPress by itself.

= 0.1.0 =
* First release.
