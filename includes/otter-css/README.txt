Copies used by the Otter layouts module, so a block setting changed in the editor gives the CSS Otter would write.

class-css-utility.php and blocks/*.php: copied from Otter Blocks 3.2.7 by ThemeIsle (https://themeisle.com/plugins/otter-blocks/),
licensed GPL-2.0-or-later, the same licence as this plugin. Only the PHP namespace was changed and a check added that
stops the files from being opened directly.
class-base-css.php: the parts of Otter's Base_CSS those files use (same code, same licence).

cssmin/*.php: tubalmartin/cssmin 4.1.1 (https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port), a PHP port of the
YUI Compressor CSS minifier, BSD 3-Clause licence (Copyright (c) 2013 Yahoo! Inc. and Tubal Martin). Bundled by Otter for
the same step. Only the PHP namespace was changed, a check added that stops the files from being opened directly, and
the minifier does not raise PHP's memory, time and
regular-expression limits (it leaves PHP's settings as they are).
