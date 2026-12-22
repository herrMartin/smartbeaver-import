# SmartBeaver Import

SmartBeaver Import is a standalone WordPress plugin for photographers who want smaller uploads while preserving color where the server can convert it safely. It adds its own menu between **Posts** and **Media**. Each successful import creates a standard WordPress media attachment.

[Download the installable ZIP](https://github.com/herrMartin/smartbeaver-import/releases/latest)

![SmartBeaver Import in the WordPress sidebar, with settings for image size, WebP quality and upload concurrency](assets/screenshot-1.png)

## Install and import

1. Download the ZIP from **Releases**, then open **Plugins → Add New Plugin → Upload Plugin** in WordPress.
2. Activate **SmartBeaver Import** and open the new sidebar entry.
3. Choose a maximum WebP height and quality. Select or drop images to start importing.
4. Open the **Media Library** to use the imported images in a post or page. The importer shows the source and output sizes when available.

![Completed example upload showing the original size, the imported size and the link to the media attachment](assets/screenshot-2.png)

## Upload progress

Each image shows its own upload percentage. After transfer, an animated bar and timer show how long the browser has been waiting for WordPress to process the image. When the import finishes, the file sizes and link to the media attachment appear.

![One image showing the time since upload finished while another image is still uploading](assets/screenshot-3.png)

## Image processing

- Imagick with WebP and ICC support converts supported embedded color profiles to sRGB and embeds the resulting profile. This includes CMYK JPEGs with a usable profile.
- Where a safe conversion is unavailable, the importer can save the source format. Existing WebP files are imported without recompressing the full-size image.
- Upload limits and permissions come from WordPress. **Auto** starts with one concurrent upload and can use two when the server reports sufficient CPU and memory.

Requires **WordPress 6.6+** and **PHP 8.0+**. Supported interface languages are English and German. The main SmartBeaver portfolio plugin is optional.

## Lizenz · License

GPL-2.0-or-later. See [LICENSE](LICENSE). The bundled sRGB profile is distributed under CC0, as documented in the [WordPress readme](readme.txt).
