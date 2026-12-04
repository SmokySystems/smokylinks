# SmokyLinks – Internal Link Suggestions

Suggests internal links while you write, adds them with one click, and shows which pages have no internal links pointing to them (orphan pages).

Works in the block editor and the classic editor. Indexes links from page builders (Elementor) and separates languages in WPML and Polylang sites.

- WordPress.org: https://wordpress.org/plugins/smokylinks/ (after approval)
- Pro version: AI semantic matching, bulk linking and more (coming soon)

## Development

The plugin has no build step. Copy the folder into `wp-content/plugins/` and activate it.

Before every release run Plugin Check with all categories on WordPress Playground.

## Release

Pushing a tag like `0.1.0` deploys the plugin to WordPress.org through `.github/workflows/deploy.yml`.
Repository secrets required: `SVN_USERNAME`, `SVN_PASSWORD`.

## License

GPL-2.0-or-later
