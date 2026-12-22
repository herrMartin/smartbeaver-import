<?php
namespace SmartBeaverImport;
defined('ABSPATH')||exit;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary header reads operate on open local streams. The WP filesystem API reads whole files.
function jpeg_icc($path){
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream the headers of the validated local JPEG without reading its pixels.
    $stream=fopen($path,'rb');
    if(!$stream)throw new \RuntimeException('color_profile');
    $parts=[];
    $total=0;
    try{
        if(fread($stream,2)!=="\xff\xd8")throw new \RuntimeException('color_profile');
        while(fread($stream,1)==="\xff"){
            do{$marker=fread($stream,1);}while($marker==="\xff");
            if($marker===''||$marker==="\xda"||$marker==="\xd9")break;
            $length=fread($stream,2);
            $length=strlen($length)===2?unpack('n',$length)[1]-2:-1;
            if($length<0)throw new \RuntimeException('color_profile');
            if($marker!=="\xe2"||$length<14){
                if(fseek($stream,$length,SEEK_CUR)!==0)throw new \RuntimeException('color_profile');
                continue;
            }
            $segment=fread($stream,$length);
            if(strlen($segment)!==$length)throw new \RuntimeException('color_profile');
            if(!str_starts_with($segment,"ICC_PROFILE\0"))continue;
            $index=ord($segment[12]);
            $count=ord($segment[13]);
            if(!$index||$index>$count||isset($parts[$index])||($total&&$total!==$count)){
                throw new \RuntimeException('color_profile');
            }
            $total=$count;
            $parts[$index]=substr($segment,14);
        }
    }finally{
        fclose($stream);
    }
    if(!$total)return '';
    if(count($parts)!==$total)throw new \RuntimeException('color_profile');
    ksort($parts);
    $icc=implode('',$parts);
    if(!valid_icc($icc)){
        throw new \RuntimeException('color_profile');
    }
    return $icc;
}

/** Inspect color and animation chunks before PNG pixel data. */
function png_characteristics($path) {
    $stream = fopen($path, 'rb');
    if (!$stream) {
        throw new \RuntimeException('image');
    }

    $chunks = [];
    try {
        if (fread($stream, 8) !== "\x89PNG\r\n\x1a\n") {
            throw new \RuntimeException('image');
        }
        while (strlen($header = fread($stream, 8)) === 8) {
            $type = substr($header, 4);
            if ($type === 'IDAT') {
                return [
                    'animated' => isset($chunks['acTL']),
                    'icc' => isset($chunks['iCCP']),
                    'other_color' => isset($chunks['cICP']) ||
                        (!isset($chunks['iCCP']) && !isset($chunks['sRGB']) &&
                            (isset($chunks['gAMA']) || isset($chunks['cHRM']))),
                ];
            }
            if (in_array($type, ['acTL', 'iCCP', 'cICP', 'sRGB', 'gAMA', 'cHRM'], true)) {
                $chunks[$type] = true;
            }
            if (fseek($stream, unpack('N', $header)[1] + 4, SEEK_CUR) !== 0) {
                break;
            }
        }
    } finally {
        fclose($stream);
    }
    throw new \RuntimeException('image');
}

function supports_color_conversion() {
    return class_exists('Imagick') &&
        (method_exists('Imagick', 'autoOrient') || method_exists('Imagick', 'autoOrientImage')) &&
        (bool) \Imagick::queryFormats('WEBP');
}

function webp_with_rgb_profile($path,$icc,$size){
    if(substr($icc,16,4)!=='RGB ')throw new \RuntimeException('color_profile');
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream only the temporary WebP previously created by WordPress.
    $source=fopen($path,'rb');
    if(!$source)throw new \RuntimeException('color_profile');
    $target='';
    $output=null;
    try{
        $header=fread($source,20);
        $bytes=filesize($path);
        if(strlen($header)!==20||substr($header,0,4)!=='RIFF'||substr($header,8,4)!=='WEBP'
            ||!in_array(substr($header,12,4),['VP8 ','VP8L'],true))throw new \RuntimeException('color_profile');
        $image_bytes=unpack('V',substr($header,16,4))[1];
        if($bytes!==20+$image_bytes+($image_bytes%2))throw new \RuntimeException('color_profile');
        $width=substr(pack('V',$size[0]-1),0,3);
        $height=substr(pack('V',$size[1]-1),0,3);
        $chunks="VP8X".pack('V',10)."\x20\0\0\0".$width.$height
            .'ICCP'.pack('V',strlen($icc)).$icc.(strlen($icc)%2?"\0":'');
        $prefix='RIFF'.pack('V',$bytes-8+strlen($chunks)).'WEBP'.$chunks.substr($header,12);
        $target=dirname($path).'/sb-'.wp_generate_password(24,false).'.webp';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Exclusive temporary output avoids touching the original JPEG or any existing WebP.
        $output=fopen($target,'xb');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write the binary RIFF header to the exclusive temporary stream.
        if(!$output||fwrite($output,$prefix)!==strlen($prefix)||stream_copy_to_stream($source,$output)!==$bytes-20){
            throw new \RuntimeException('color_profile');
        }
    }catch(\Throwable $error){
        if($output){fclose($output);wp_delete_file($target);}
        throw $error;
    }finally{
        fclose($source);
    }
    fclose($output);
    return $target;
}
// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fread

/** Encode a verified local JPEG or PNG. The caller owns the returned temporary file. */
function encode_webp($path, $mime, $icc, $cmyk, $png_has_icc, $quality, $max_height, $effort) {
    $tmp = dirname($path) . '/fwi-' . wp_generate_password(24, false) . '.webp';
    if (supports_color_conversion()) {
        $image = new \Imagick();
        try {
            $image->readImage($path);
            if ($image->getNumberImages() !== 1) {
                throw new \RuntimeException('animated');
            }
            if ($png_has_icc) {
                $icc = $image->getImageProfile('icc');
                if (!valid_icc($icc)) {
                    throw new \RuntimeException('color_profile');
                }
            }

            $srgb = '';
            if ($icc !== '') {
                $srgb = file_get_contents(__DIR__ . '/sRGB-v2-magic.icc');
                if (!$srgb ||
                    (!$image->getImageProfiles('icc', false) && !$image->profileImage('icc', $icc)) ||
                    !$image->profileImage('icc', $srgb)) {
                    throw new \RuntimeException('color_profile');
                }
            }
            if (method_exists($image, 'autoOrient')) {
                $image->autoOrient();
            } else {
                $image->autoOrientImage();
            }
            $image->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
            if ($image->getImageHeight() > $max_height &&
                !$image->resizeImage(0, $max_height, \Imagick::FILTER_LANCZOS, 1)) {
                throw new \RuntimeException('resize');
            }
            foreach (['exif', 'xmp', 'iptc'] as $profile) {
                if ($image->getImageProfiles($profile, false)) {
                    $image->removeImageProfile($profile);
                }
            }

            $image->setImageFormat('webp');
            $image->setOption('webp:method', (string) $effort);
            $image->setOption('webp:thread-level', '1');
            $image->setOption('webp:quality', (string) $quality);
            $image->setOption('webp:lossless', $quality === 100 ? 'true' : 'false');
            if (!$image->setCompressionQuality($quality) ||
                !$image->setImageCompressionQuality($quality) || !$image->writeImage($tmp)) {
                throw new \RuntimeException('encode');
            }
            webp_size($tmp, $image->getImageWidth(), $image->getImageHeight());
            if ($srgb !== '' && file_get_contents($tmp, false, null, 30, 8 + strlen($srgb)) !==
                'ICCP' . pack('V', strlen($srgb)) . $srgb) {
                throw new \RuntimeException('color_profile');
            }
            return ['path' => $tmp, 'color' => $srgb !== '' ? 'srgb' : 'untagged'];
        } catch (\Throwable $error) {
            wp_delete_file($tmp);
        } finally {
            $image->clear();
        }
    }

    // GD cannot transform ICC profiles. Preserve RGB profiles with the original pixel color space.
    if ($mime !== 'image/jpeg' || $cmyk || ($icc !== '' && substr($icc, 16, 4) !== 'RGB ') ||
        !function_exists('imagewebp')) {
        throw new \RuntimeException('color_profile');
    }

    $gd_only = static function () {
        return ['WP_Image_Editor_GD'];
    };
    add_filter('wp_image_editors', $gd_only, PHP_INT_MAX);
    try {
        $editor = wp_get_image_editor($path, ['mime_type' => 'image/jpeg']);
    } finally {
        remove_filter('wp_image_editors', $gd_only, PHP_INT_MAX);
    }
    if (is_wp_error($editor) || is_wp_error($editor->maybe_exif_rotate())) {
        throw new \RuntimeException('editor');
    }
    if ($editor->get_size()['height'] > $max_height &&
        is_wp_error($editor->resize(null, $max_height, false))) {
        throw new \RuntimeException('resize');
    }

    $set_quality = static function ($value, $output_mime) use ($quality) {
        return $output_mime === 'image/webp' ? $quality : $value;
    };
    add_filter('wp_editor_set_quality', $set_quality, PHP_INT_MAX, 2);
    try {
        if (is_wp_error($editor->set_quality($quality)) || is_wp_error($editor->save($tmp, 'image/webp'))) {
            throw new \RuntimeException('encode');
        }
        $dimensions = $editor->get_size();
        $size = webp_size($tmp, $dimensions['width'], $dimensions['height']);
        if ($icc !== '') {
            $with_profile = webp_with_rgb_profile($tmp, $icc, $size);
            wp_delete_file($tmp);
            $tmp = $with_profile;
        }
        return ['path' => $tmp, 'color' => $icc !== '' ? 'preserved' : 'untagged'];
    } catch (\Throwable $error) {
        wp_delete_file($tmp);
        throw $error;
    } finally {
        remove_filter('wp_editor_set_quality', $set_quality, PHP_INT_MAX);
    }
}

function valid_icc($icc) {
    return is_string($icc) && strlen($icc) >= 132 && substr($icc, 36, 4) === 'acsp' &&
        unpack('N', $icc)[1] === strlen($icc);
}

function webp_size($path, $width, $height) {
    $size = is_file($path) ? wp_getimagesize($path) : false;
    if (!$size || $size['mime'] !== 'image/webp' || $size[0] !== $width || $size[1] !== $height) {
        throw new \RuntimeException('encode');
    }
    return $size;
}
