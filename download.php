<?php

$fa = $_POST["btn"] ?? '';
if (!is_string($fa)) {
  die("エラー: アイコンが指定されていません。");
}
$fa = urldecode($fa);

// PHP Font Awesome to PNG
include("icons.data.php");
if (!isset($icons[$fa])) {
  die("エラー: 指定されたアイコンは見つかりません。");
}

// 3つのフォントファイルをスタイル別に定義
// サーバー上の実際の配置パス・ファイル名に合わせて調整してください
$fontFiles = [
    'solid'   => './fa-solid-900.ttf',
    'regular' => './fa-regular-400.ttf',
    'brands'  => './fa-brands-400.ttf'
];

// 色の指定(favicon color)
$colorcode = $_POST["color"];
$colorcode = preg_replace("/#/", "", $colorcode);
// can not use 255,0,255 as it is reserved color for background triming
if(strtolower($colorcode) == "ff00ff"){
  $colorcode = "000000";
}
// 「******」という形になっているはずなので、2つずつ「**」に区切る
// そしてhexdec関数で変換して配列に格納する
$array_colorcode['red'] = hexdec(substr($colorcode, 0, 2));
$array_colorcode['green'] = hexdec(substr($colorcode, 2, 2));
$array_colorcode['blue'] = hexdec(substr($colorcode, 4, 2));

// 色反転時は白いアイコンを、選択色の背景上に描画する
$invertColors = isset($_POST["invert"]) && $_POST["invert"] === "1";

// サイズの指定(favicon size)
$allowedSizes = ['16', '24', '32', '48', '64', '96', '128', '256', '512', '1024'];
$requestedSizes = $_POST["size"] ?? [];
if (is_string($requestedSizes)) {
  $requestedSizes = [$requestedSizes];
}
if (!is_array($requestedSizes)) {
  die("エラー: サイズの指定が正しくありません。");
}
$sizes = [];
foreach ($requestedSizes as $requestedSize) {
  if (!is_string($requestedSize) || !in_array($requestedSize, $allowedSizes, true)) {
    die("エラー: 指定されたサイズは対応していません。");
  }
  $sizes[] = $requestedSize;
}
$sizes = array_values(array_unique($sizes));
if (count($sizes) === 0) {
  die("エラー: サイズを1つ以上選択してください。");
}
sort($sizes, SORT_NUMERIC);

// フォーマット(ico or png)
$format = $_POST["format"] ?? '';
if (!is_string($format) || !in_array($format, ['ico', 'png'], true)) {
  die("エラー: 指定された形式は対応していません。");
}
if ($format === 'ico' && (int)end($sizes) > 256) {
  die("エラー: ICO形式は256pxまでです。512px以上はPNG形式を選択してください。");
}
if (count($sizes) > 1 && !class_exists('ZipArchive')) {
  die("エラー: ZIP形式でのダウンロードにはPHPのZipArchive拡張が必要です。");
}

$generatedFiles = [];
foreach ($sizes as $requestedSize) {
  $outputSize = (int)$requestedSize;
  $outputDir = './output/' . $outputSize;
  $width = $height = $outputSize * 3;
  $fontSize = $outputSize;
  $padding = (int)ceil($outputSize / 25);
  $text = html_entity_decode($icons[$fa]['code'], ENT_QUOTES, 'UTF-8');
  $iconStyle = isset($icons[$fa]['style']) ? $icons[$fa]['style'] : 'solid';
  $font = isset($fontFiles[$iconStyle]) ? $fontFiles[$iconStyle] : $fontFiles['solid'];
  $fileName = sprintf("%s/%s.png", $outputDir, $fa);

  if (!is_dir($outputDir) && !mkdir_recursive($outputDir, 0777)) {
    die("エラー: 出力先ディレクトリを作成できません。");
  }

  $im = imagecreatetruecolor($width, $height);
  imagealphablending($im, false);

  if ($invertColors) {
    $fontC = imagecolorallocate($im, 255, 255, 255);
  } else {
    $fontC = imagecolorallocate($im, $array_colorcode['red'], $array_colorcode['green'], $array_colorcode['blue']);
  }

  $bgc = imagecolorallocatealpha($im, 255, 0, 255, 127);
  imagefilledrectangle($im, 0, 0, $width, $height, $bgc);
  imagealphablending($im, true);

  list($fontX, $fontY) = ImageTTFCenter($im, $text, $font, $fontSize);
  imagettftext($im, $fontSize, 0, $fontX, $fontY, $fontC, $font, $text);

  imagealphablending($im, false);
  imagesavealpha($im, true);
  imagetrim($im, $bgc, $padding);
  imagecanvas($im, $outputSize, $bgc, $padding);

  if ($invertColors) {
    $invertedImage = imagecreatetruecolor($outputSize, $outputSize);
    $invertedBackground = imagecolorallocate(
      $invertedImage,
      $array_colorcode['red'],
      $array_colorcode['green'],
      $array_colorcode['blue']
    );
    imagefill($invertedImage, 0, 0, $invertedBackground);
    imagealphablending($invertedImage, true);
    imagecopy($invertedImage, $im, 0, 0, 0, 0, $outputSize, $outputSize);
    imagedestroy($im);
    $im = $invertedImage;
  }

  if (!imagepng($im, $fileName)) {
    imagedestroy($im);
    die("エラー: PNG画像を作成できません。");
  }
  imagedestroy($im);

  if ($format === 'ico') {
    $destination = $outputDir . '/' . $fa . '.ico';
    $pngData = file_get_contents($fileName);
    if ($pngData === false) {
      unlink($fileName);
      die("エラー: PNG画像を読み込めません。");
    }
    $pngSize = strlen($pngData);
    $icoSize = ($outputSize >= 256) ? 0 : $outputSize;
    $icoHeader = pack("vvv", 0, 1, 1);
    $icoDirectory = pack("CCCCvvVV", $icoSize, $icoSize, 0, 0, 1, 32, $pngSize, 22);
    if (file_put_contents($destination, $icoHeader . $icoDirectory . $pngData) === false) {
      unlink($fileName);
      die("エラー: ICO画像を作成できません。");
    }
    unlink($fileName);
  } else {
    $destination = $fileName;
  }

  $archiveName = count($sizes) > 1
    ? $fa . '-' . $outputSize . 'x' . $outputSize . '.' . $format
    : $fa . '.' . $format;
  $generatedFiles[] = ['path' => $destination, 'archiveName' => $archiveName];
}

if (count($generatedFiles) > 1) {
  $zipPath = tempnam(sys_get_temp_dir(), 'favicon-');
  if ($zipPath === false) {
    foreach ($generatedFiles as $generatedFile) {
      unlink($generatedFile['path']);
    }
    die("エラー: ZIPファイルを作成できません。");
  }

  $zip = new ZipArchive();
  if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    unlink($zipPath);
    foreach ($generatedFiles as $generatedFile) {
      unlink($generatedFile['path']);
    }
    die("エラー: ZIPファイルを作成できません。");
  }

  foreach ($generatedFiles as $generatedFile) {
    if (!$zip->addFile($generatedFile['path'], $generatedFile['archiveName'])) {
      $zip->close();
      unlink($zipPath);
      foreach ($generatedFiles as $fileToRemove) {
        unlink($fileToRemove['path']);
      }
      die("エラー: ZIPファイルに画像を追加できません。");
    }
  }

  if (!$zip->close()) {
    unlink($zipPath);
    foreach ($generatedFiles as $generatedFile) {
      unlink($generatedFile['path']);
    }
    die("エラー: ZIPファイルを完成できません。");
  }

  foreach ($generatedFiles as $generatedFile) {
    unlink($generatedFile['path']);
  }
  $destination = $zipPath;
  $downloadName = $fa . '-favicons.zip';
  $contentType = 'application/zip';
} else {
  $destination = $generatedFiles[0]['path'];
  $downloadName = $fa . '.' . $format;
  $contentType = 'application/force-download';
}

header('Content-Type: ' . $contentType);
header('Content-Length: ' . filesize($destination));
header('Content-disposition: attachment; filename="' . $downloadName . '"');
readfile($destination);
unlink($destination);



function mkdir_recursive($pathname, $mode)
{
    is_dir(dirname($pathname)) || mkdir_recursive(dirname($pathname), $mode);
    return is_dir($pathname) || @mkdir($pathname, $mode);
}

function ImageTTFCenter($image, $text, $font, $size, $angle = 45) 
{
    $xi = imagesx($image);
    $yi = imagesy($image);

    // First we create our bounding box for the first text
    $box = imagettfbbox($size, $angle, $font, $text);

    $xr = abs(max($box[2], $box[4]));
    $yr = abs(max($box[5], $box[7]));

    // compute centering
    $x = intval(($xi - $xr) / 2);
    $y = intval(($yi + $yr) / 2);

    //echo $x;echo '|';  echo $y;exit;
    return array($x, $y);
}

function imagetrim(&$im, $bg, $pad=null){

    // Calculate padding for each side.
    if (isset($pad)){
        $pp = explode(' ', $pad);
        if (isset($pp[3])){
            $p = array((int) $pp[0], (int) $pp[1], (int) $pp[2], (int) $pp[3]);
        }else if (isset($pp[2])){
            $p = array((int) $pp[0], (int) $pp[1], (int) $pp[2], (int) $pp[1]);
        }else if (isset($pp[1])){
            $p = array((int) $pp[0], (int) $pp[1], (int) $pp[0], (int) $pp[1]);
        }else{
            $p = array_fill(0, 4, (int) $pp[0]);
        }
    }else{
        $p = array_fill(0, 4, 0);
    }

    // Get the image width and height.
    $imw = imagesx($im);
    $imh = imagesy($im);

    // Set the X variables.
    $xmin = $imw;
    $xmax = 0;

    // Start scanning for the edges.
    for ($iy=0; $iy<$imh; $iy++){
        $first = true;
        for ($ix=0; $ix<$imw; $ix++){
            $ndx = imagecolorat($im, $ix, $iy);
            if ($ndx != $bg){
                if ($xmin > $ix){ $xmin = $ix; }
                if ($xmax < $ix){ $xmax = $ix; }
                if (!isset($ymin)){ $ymin = $iy; }
                $ymax = $iy;
                if ($first){ $ix = $xmax; $first = false; }
            }
        }
    }

    // The new width and height of the image. (not including padding)
    $imw = 1+$xmax-$xmin; // Image width in pixels
    $imh = 1+$ymax-$ymin; // Image height in pixels

    // Make another image to place the trimmed version in.
    $im2 = imagecreatetruecolor($imw+$p[1]+$p[3], $imh+$p[0]+$p[2]);

    // Make the background of the new image the same as the background of the old one.
    $bg2 = imagecolorallocatealpha($im2, ($bg >> 16) & 0xFF, ($bg >> 8) & 0xFF, $bg & 0xFF, 127);
    imagefill($im2, 0, 0, $bg2);
  imagealphablending($im2, true);

    // Copy it over to the new image.
    imagecopy($im2, $im, $p[3], $p[0], $xmin, $ymin, $imw, $imh);

    // To finish up, we replace the old image which is referenced.
    imagealphablending($im2,false);
    imagesavealpha($im2,true);
    $im = $im2;
    //imagedestroy($im2);
}

function imagecanvas(&$im, $size, $bg, $padding)
{
  $srcW = imagesx($im);
  $srcH = imagesy($im);
  
  $srcRatio = $srcW/$srcH;
  
  $im2 = imagecreatetruecolor($size, $size);
  $bg2 = imagecolorallocatealpha($im2, ($bg >> 16) & 0xFF, ($bg >> 8) & 0xFF, $bg & 0xFF, 127);
  //imagefilledrectangle($im2, 0, 0, $size,$size, $bg2);
  imagefill($im2, 0, 0, $bg2);
  imagealphablending($im2, true);
  
  // init
  $dstX = $dstY = $srcX = $srcY = 0;
  $dstW = $dstH = $size;

  // if source size is smaller than output size
  if($srcW < $size && $srcH < $size)
  {
    $dstW = $srcW; $dstH = $srcH;
  }
  // if source is bigger than output
  else
  {
    // use padding
    // if horizontal long
    if($srcW > $srcH)
    {
      $dstW = $size - $padding;
      $dstH = (int)(($dstW/$srcW)*$srcH);
    }
    // if vertically long or equal(square)
    else
    {
      $dstH = $size - $padding;
      $dstW = (int)(($dstH/$srcH)*$srcW);
    }  
  }
  
  $dstX = (int)(($size - $dstW)/2);
  $dstY = (int)(($size - $dstH)/2);
  
  // imagecopyresampled ( resource $dst_image , resource $src_image , int $dst_x , int $dst_y , int $src_x , int $src_y , int $dst_w , int $dst_h , int $src_w , int $src_h )
  imagecopyresampled($im2, $im, $dstX, $dstY, $srcX, $srcY, $dstW, $dstH, $srcW, $srcH);
  
  imagealphablending($im2,false);
  imagesavealpha($im2,true);
  $im = $im2;
  //imagedestroy($im2);
}

?>
