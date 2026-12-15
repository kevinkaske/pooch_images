# Changelog

What changed in each release of pooch_images.

## Unreleased
Nothing yet.

## [0.2.0] - 2026-12-14
Fixes from testing the plugin, and cleaner GIFs.

### Security
- GIFs are saved without their comments, XMP and anything added after the end of the image, which 0.1.0 kept. Their
  frames, timing and loop count are unchanged. With `strip_metadata` off they're still kept as they are.

### Changed
- An empty `types` setting throws an `InvalidArgumentException`. It used to refuse every upload with "Upload a  image."

### Fixed
- A GIF that's cut short is refused instead of saved. With `strip_metadata` off, so is any other image that
  can't be decoded.
- `saveAll()` deletes the images it already saved when a later one can't be written, not only when one is refused.
- The example gallery in `setup/` adds all the photos or none: if the database refuses one, the rows are rolled back and
  the files deleted. If you copied `photos_controller.php`, copy the change to `create()` too.
- Two `sizes` with the same width are listed once in `srcset`, and `regenerate()` counts their copy once.
- With `strip_metadata` off, `srcset` gives the width a turned phone photo is shown at, not the width it's stored at.
- Small limits are shown in bytes or pixels, not as "0 KB" or "0 megapixels".

## [0.1.0] - 2026-12-12
The first release.

### Added
- `PoochImages\Images`: saves uploaded images after checking their contents, size and pixels, under random names,
  without metadata and turned upright, with resized copies for each width in `sizes`.
- `saveAll()` for multiple uploads (all or nothing), `saveFile()`, `delete()`, `regenerate()`.
- View helpers `poochImageUrl()`, `poochImageSrcset()` and `poochImageAttributes()`, which work for apps served from a
  folder.
- `PoochImages\HasImages` for controllers and jobs; an example gallery and a resize job in `setup/`.

[0.2.0]: https://github.com/kevinkaske/pooch_images/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/kevinkaske/pooch_images/releases/tag/v0.1.0
