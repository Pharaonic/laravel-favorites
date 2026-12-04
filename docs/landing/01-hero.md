---
view: components.packages.package-hero
badges:
  - label: Laravel Package
    color: blue
  - label: "{package.latestVersionLabel}"
    color: green
  - label: "{package.license} License"
    color: purple
  - label: "{package.downloadsShort}+ downloads"
    color: blue
  - label: AI Ready · Laravel Boost
    color: violet
eyebrow: "{package.name}"
title: One favorite per pair,
highlight: guaranteed by the database
buttons:
  - label: View Full Documentation
    href: "{card.docsUrl}"
    style: primary
    icon: arrow-right
  - label: View on GitHub
    href: "{package.githubUrl}"
    style: ghost
    external: true
install: "{card.install}"
labels:
  copy: Copy
  copied: Copied!
---

Add `CanFavorite` to the model that favorites and `HasFavorites` to the model that is favorited, run one migration, and write `$user->favorite($post)`. A unique index keeps each pair to one row, even when two requests arrive at once. It is AI ready: `php artisan boost:install` teaches your coding agent the package through Laravel Boost.
