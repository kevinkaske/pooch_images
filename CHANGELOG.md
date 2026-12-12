# Changelog

What changed in each release of pooch_images.

## Unreleased
### Added
- `PoochImages\Images`: saves uploaded images after checking their contents, size and pixels, under random names,
  without metadata and turned upright, with resized copies for each width in `sizes`.
- `saveAll()` for multiple uploads (all or nothing), `saveFile()`, `delete()`, `regenerate()`.
- View helpers `poochImageUrl()`, `poochImageSrcset()` and `poochImageAttributes()`, which work for apps served from a
  folder.
- `PoochImages\HasImages` for controllers and jobs; an example gallery and a resize job in `setup/`.
