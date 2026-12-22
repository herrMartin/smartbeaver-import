=== SmartBeaver Import ===
Contributors: smartbeaver
Tags: webp, image optimization, media library, icc, photography
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Import photos into the standard WordPress Media Library with color-managed WebP conversion.

== Description ==

Choose SmartBeaver Import in the WordPress admin sidebar, then select or drop images to start importing immediately. WordPress creates a standard media attachment for every successful import. The plugin works independently of SmartBeaver and supports English and German.

* Imagick with WebP and ICC support converts supported embedded profiles from JPEG and PNG to sRGB and embeds the resulting profile. This includes supported CMYK JPEGs.
* With GD, JPEGs with embedded RGB profiles can be converted to WebP while keeping the original profile. This fallback skips generating new preview sizes for those WebPs to avoid stripping the profile.
* If the colors cannot be handled safely, the file is stored in its source format. Animated PNGs are kept as PNGs. Existing WebP files are imported without recompressing the full-size image.
* WordPress applies the site's upload permissions and file size limits.

== Installation ==

1. Open Plugins → Add New Plugin → Upload Plugin and select the ZIP.
2. Install and activate the plugin.
3. Open SmartBeaver Import between Posts and Media in the admin sidebar.

== Screenshots ==

1. The SmartBeaver Import sidebar entry and settings for WebP size, quality, and parallel uploads.
2. A completed import with the original size, the imported size, and a link to the media attachment.
3. Per-image upload progress and the time elapsed since the upload finished.

== Performance ==

* Maximum WebP height defaults to 2880 px. The slider offers 1080, 1440, 1920, and 2880 px. Smaller output images require less work for WebP encoding and usually take less space. PHP must still decode the original image.
* WebP quality defaults to 80. The slider offers 75, 80, 85, 90, and 92. The best setting depends on the photos and the desired file size.
* Encoding effort applies to Imagick. Fast uses WebP method 0, Balanced uses method 3, and Higher compression effort uses method 6. Lower effort prioritizes encoding time at the chosen quality.
* Auto starts with one upload and can use two if Linux cgroup v2 reports a sufficient CPU quota and free memory. Hosts with insufficient or unavailable measurements stay at one. If an upload fails in Auto, the rest of the batch uses one upload at a time. Manual modes allow one, two, or three parallel uploads.

== Credits ==

Image conversion adapted from SmartBeaver (https://github.com/herrMartin/smartbeaver), GPLv2 or later.
The bundled sRGB-v2-magic.icc is from Compact ICC Profiles by saucecontrol (https://github.com/saucecontrol/Compact-ICC-Profiles), released under CC0 1.0 (https://creativecommons.org/publicdomain/zero/1.0/).

== Changelog ==

= 1.4.1 =
* Show elapsed waiting time for each image after its upload finishes.

= 1.4.0 =
* Show byte-based upload progress for each image, followed by a separate server processing indicator.

= 1.3.1 =
* Moved SmartBeaver Import to its own WordPress admin menu between Posts and Media.

= 1.3.0 =
* Start importing immediately after selecting or dropping image files.

= 1.2.1 =
* Ensure Auto can start a sequential upload with older cached importer scripts.

= 1.2.0 =
* Added a conservative automatic upload mode.
* Show source size, final attachment size, and percentage change for each successful import.

= 1.1.0 =
* Renamed to SmartBeaver Import and added the original logo and support panel.
* Added height and quality sliders with presets and help for import performance settings.

= 1.0.0 =
* Initial release.
