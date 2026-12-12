# pooch_images

Image uploads for [Pooch](https://github.com/kevinkaske/pooch) apps. Uploads are checked by their content, not their
file name, limited in size, and saved under random names. Resized copies are made with GD (with photo orientation fixed
and transparency kept), with helpers for `srcset`, and deleting an image removes its copies.

**In development: not released yet.**

Requires PHP 8.3+ with the GD and fileinfo extensions, and Pooch 1.6+.

## License

MIT
