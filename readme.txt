=== Xaviercode AI-Friendly Content Blocks ===
Contributors: xaviercode
Tags: summary, comparison table, breadcrumbs, schema, ai search
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.6.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Three easy blocks for your pages: a short summary, a comparison table and a breadcrumb trail that people, Google and AI assistants understand.

== Description ==

Google and AI assistants such as ChatGPT like pages that answer a question quickly and lay facts out clearly. This plugin gives you three simple blocks for writing pages that way. They also add the hidden labels that help search engines and AI tools understand what each part is.

You do not need to know anything about search or code. Add a block, type your text, and it is done. Everything is free. Nothing is locked and there is no paid version.

= The three blocks =

* **Short Summary.** One paragraph of 40 to 80 words that answers the main question of the page. A live word count tells you when you are in range.
* **Comparison Table.** Options side by side, one row per feature, for example three plans or two products. Type straight into the table. Each value is tied to its row and column, so a machine reading it knows what each number means.
* **Breadcrumb Trail.** The little "Home › Section › Page" line that shows visitors where they are. It builds itself from your pages and categories, or you type your own.

Find them in the editor: click + and search for "summary", "comparison" or "breadcrumb". Each one also works as a shortcode (shown below) for older editors, widgets and themes. They follow your theme's colours and need no settings.

= Reading options for visitors (off until you switch it on) =

A small "Reading options" button for your visitors. A visitor can choose larger text, higher contrast, underlined links, no animations or an easier font. Their choice stays in their own browser. No cookie is set and nothing is sent to your site. Switch it on under Settings → Reading.

= Keeps your Otter Blocks pages looking the same (off until you switch it on) =

Only for sites built with the Otter Blocks plugin. If you want to remove Otter, this plugin keeps your pages' layouts looking the same without it, and lets you keep editing them. Before you ever turn Otter back on, one button gives your pages back to Otter. Details are further down.

= What it does not do =

So you know where its job ends:

* It does not write your text. There is no AI writing in it.
* It is not a full SEO plugin. It does not set page titles, descriptions or sitemaps.
* It cannot promise that Google or an AI assistant will show your page. It only makes your page easier for them to read.
* The reading options help people read. They do not make a site meet accessibility laws on their own.
* For Otter sites, it keeps only the layout blocks (sections, columns, headings, buttons and icons). Accordions, sliders, forms, maps and other Otter blocks still need Otter.
* It does not connect to any outside service. Everything is served from your own site.
* It has no custom CSS field. Add custom CSS in the Site Editor or the Customizer (Additional CSS).

= Shortcodes =

Summary:

`[xaviercode_summary]Your 40 to 80 word summary.[/xaviercode_summary]`

Comparison table: the first line holds the column headings, and cells are separated by a vertical bar. A Markdown table pasted in works too.

`[xaviercode_comparison caption="Plans compared"]
Feature | Basic | Pro
Storage | 10 GB | 100 GB
Support | Email | Phone and email
[/xaviercode_comparison]`

Breadcrumb, built automatically:

`[xaviercode_breadcrumb]`

Breadcrumb, your own trail (text | address, one step per line, with no address on the last step):

`[xaviercode_breadcrumb]
Home | /
Guides | /guides/
This guide
[/xaviercode_breadcrumb]`

In a theme template: `<?php echo do_shortcode( '[xaviercode_breadcrumb]' ); ?>`

= Otter Blocks pages: the details =

If your website was built with the Otter Blocks plugin, this plugin can take over from it. It is off until you switch it on at Tools > Otter layouts (that screen appears only on websites with Otter content). Then switch Otter off and your pages keep their look: the plugin loads the same layout styles (sections, columns, headings, button groups, buttons and icons), each block's CSS (written again from the block's own settings), Otter's button colours and the Font Awesome icons, only on the pages that use them. Otter's visibility conditions (who, when and on which screens a block shows) keep working. Conditions on a visitor's user meta, a page's custom fields or a cookie read only the names an administrator lists on that screen (none by default), never protected names or WordPress's own. It does nothing while Otter is active.

To keep editing those pages in the block editor, convert them on the same screen. Each page's Otter blocks become Xaviercode blocks with exactly the same HTML. Every page is checked before it is saved, the original is kept, and "Restore" puts it back. "Convert all" and "Restore all" change only the pages the person clicking may edit. In the editor each block offers Otter's settings for it (columns and layouts, spacing, colours, backgrounds, overlays, borders, shadows, heading level and text, button text, links and icons, visibility conditions). New sections, columns, headings, buttons and icons can be added, and copies get their own id. The page's layout CSS follows the blocks' settings. The button colours used by every Otter button are on the Tools screen. They are kept in Otter's own setting, so Otter uses them too when it is switched back on.

Hide a section on desktops, tablets or phones, reverse the column order on stacked layouts, and set the width and height per device, as in Otter.

Before switching Otter back on, click "Restore all" on that screen: Otter does not know the Xaviercode copies of its blocks. Pages nobody edited go back exactly as they were. Pages edited since the conversion, and new pages made with these blocks, go back to Otter's blocks with their latest text, links and settings. A page that cannot be given back exactly is named on the screen. It shows its version from before the conversion, and the edited version is its latest revision.

Nothing else of Otter's is changed. The CSS Otter saved for each page stays as Otter saved it and is not used by this plugin. After "Restore all", Otter writes the CSS of a block you changed when you next update that page with Otter active.

Custom CSS typed into an Otter block (Otter's "Custom CSS" setting) is not printed by this plugin. Move it to the Site Editor or the Customizer (Additional CSS).

Other Otter blocks (accordions, sliders, forms, maps and so on) are not handled by this plugin. Keep Otter active on sites that use them.

This plugin is not made by, or affiliated with, the makers of Otter Blocks.

= For developers =

* `xaviercode_content_blocks_summary_words` filter: change the 40 to 80 word range, e.g. `array( 'min' => 30, 'max' => 60 )`.
* `xaviercode_content_blocks_breadcrumb_items` filter: change the trail before it is drawn. Receives the list of steps (each with `label` and `url`) and `'auto'` or `'custom'`.
* `xaviercode_content_blocks_breadcrumb_schema` filter: return false to leave out the schema.org markup, for example when an SEO plugin already describes your breadcrumbs.
* `xaviercode_content_blocks_load_styles` filter: return false to style the blocks entirely from your theme.
* CSS classes: `xaviercode-summary`, `xaviercode-comparison` (with `xaviercode-comparison__table` inside), `xaviercode-breadcrumb`.

== External services ==

This plugin does not connect to any external service. Everything it uses, including the Font Awesome icons for converted layout pages, is served from your own site.

== Installation ==

1. In your WordPress dashboard go to Plugins → Add New, search for "Xaviercode AI-Friendly Content Blocks", press Install, then Activate.
2. Open a page in the editor, click + and search for "summary", "comparison" or "breadcrumb".
3. Optional: to offer reading options to visitors, switch them on under Settings → Reading.
4. Optional, only for sites built with Otter Blocks: open Tools → Otter layouts.

== Frequently Asked Questions ==

= Why 40 to 80 words? =

It's long enough to answer a question properly and short enough to be quoted whole in a search result or an AI answer. A developer can change the range with a filter (see above).

= My summary is over 80 words. What happens? =

The editor tells you. On the page, the summary stops at the 80th word and ends with "…".

= Something is wrong with my table. What do visitors see? =

Nothing: the table is left out. If you're signed in with permission to edit, you see a short note in its place saying what to fix.

= WordPress has its own Breadcrumbs block now. Why use this one? =

This one works on every WordPress this plugin supports (see the top of this readme), can show a trail you type in yourself, and adds schema.org BreadcrumbList markup for search engines.

= I already have an SEO plugin that adds breadcrumb markup. =

That's fine. To avoid describing the same trail twice, a developer can switch this plugin's markup off with the `xaviercode_content_blocks_breadcrumb_schema` filter.

= Where do I add custom CSS? =

In WordPress itself: in the Site Editor (Appearance > Editor > Styles > Additional CSS) for block themes, or in Appearance > Customize > Additional CSS for classic themes. This plugin has no custom CSS field and does not print custom CSS saved by Otter Blocks.

= Does the plugin call any outside service? =

No. Everything, including the Font Awesome icons for converted layout pages, is served from your own site. The plugin sends nothing to anybody.

= What happens when I delete the plugin? =

Its settings are removed. The blocks and shortcodes already in your posts stay in the posts but stop showing on the page. Pages converted from Otter keep their content (and the copy of their Otter version). Restore them first if you are going back to Otter.

== Source code and credits ==

All of this plugin's own JavaScript and PHP is included unminified. For pages made with Otter Blocks, it also includes:

* From Otter Blocks 3.2.7 by Themeisle (GPLv2 or later, source: https://github.com/Codeinwp/otter-blocks): the front-end styles of the six layout blocks, as Otter ships them (compiled from the SCSS files in that repository), and the PHP classes that write those blocks' CSS. Only the PHP namespace was changed, a check was added that stops the files from being opened directly, and Otter Pro's dynamic image filter was left out.
* The CSS minifier tubalmartin/cssmin 4.1.1 (BSD 3-Clause, source: https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port), with the namespace changed and the same check added. It does not change PHP settings.
* Font Awesome Free 5.15.4 (code MIT, icons CC BY 4.0, fonts SIL OFL 1.1, source: https://github.com/FortAwesome/Font-Awesome), unchanged.

Each folder holds its licence notes.

== Screenshots ==

1. The Short Summary block in the editor, with its live word count.
2. A Comparison Table on the page.
3. A Breadcrumb Trail on the page, built from the page's parents.
4. Tools > Otter layouts: keep pages made with Otter's layout blocks after switching Otter off, and convert them.

== Changelog ==

= 0.6.9 =
* New name: Xaviercode AI-Friendly Content Blocks.
* First release on WordPress.org.
* Short Summary, Comparison Table and Breadcrumb Trail blocks with live previews, each also a shortcode.
* Reading options for visitors, off until you switch it on under Settings > Reading.
* Keeps pages made with Otter Blocks' layout blocks showing after Otter is switched off, with conversion to editable blocks and "Restore all".
* "Convert all" and "Restore all" change only the pages the person may edit. Visibility conditions on user meta, custom fields and cookies read only the names an administrator lists.

== Upgrade Notice ==

= 0.6.9 =
First release on WordPress.org.
