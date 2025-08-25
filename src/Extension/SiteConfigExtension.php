<?php

namespace KhalsaJio\FaviconGenerator\Extension;

use Imagick;
use Exception;
use ZipArchive;
use SimpleXMLElement;
use SilverStripe\Assets\File;
use SilverStripe\Assets\Image;
use SilverStripe\Assets\Folder;
use SilverStripe\Assets\Upload;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\TextField;
use SilverStripe\Assets\Filesystem;
use SilverStripe\Forms\HeaderField;
use SilverStripe\ORM\DataExtension;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Versioned\Versioned;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Assets\Upload_Validator;
use SilverStripe\ORM\ValidationException;
use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\Storage\AssetContainer;
use UncleCheese\DisplayLogic\Forms\Wrapper;

class SiteConfigExtension extends DataExtension
{
    private static $db = [
        // Favicon related fields
        'FaviconManifestThemeColour' => 'Varchar(10)',
        'FaviconMSAppTileColour'     => 'Varchar(10)',
        'FaviconMaskIconColour'      => 'Varchar(10)',
        'FaviconGenerationMode'      => 'Enum("zip,single_image", "zip")',
        'AutoGenerateFromSource'     => 'Boolean',
    ];

    private static $has_one = [
        // Favicon related fields
        'FaviconArchiveZip'    => File::class,
        'SourceFaviconImage'   => Image::class, // New: Source image for generation
        'Favicon'              => Image::class, // .ico image with size 48x48
        'Favicon16x16'         => Image::class, // .png image with size 16x16
        'Favicon32x32'         => Image::class, // .png image with size 32x32
        'AndroidChrome192x192' => Image::class, // .png image with size 192x192
        'AndroidChrome256x256' => Image::class, // .png image with size 256x256
        'AndroidChrome384x384' => Image::class, // .png image with size 384x384 (optional)
        'AppleTouchIcon'       => Image::class, // .png image with size 180x180
        'MSTile150x150'        => Image::class, // .png image with size 270x270
        'SafariPinnedTab'      => File::class,  // .svg file
        'BrowserConfig'        => File::class,  // .xml file
        'Manifest'             => File::class,  // .json file
    ];

    /**
     * @var string[]
     */
    private static $defaults = [
        // Default values used in the online favicon generator https://realfavicongenerator.net/
        'FaviconManifestThemeColour' => '#ffffff',
        'FaviconMSAppTileColour'     => '#174a5b',
        'FaviconMaskIconColour'      => '#a2b7bd',
        'FaviconGenerationMode'      => 'zip',
        'AutoGenerateFromSource'     => true,
    ];

    /**
     * @var array
     */
    private static $file_to_handler_mapping = [
        'favicon.ico' => [
            'RelName' => 'Favicon',
            'Handler' => 'copyImage',
            'Size'    => 'width="48" height="48"',
            'Dimensions' => [48, 48],
        ],
        'favicon-16x16.png' => [
            'RelName' => 'Favicon16x16',
            'Handler' => 'copyImage',
            'Size'    => 'width="16" height="16"',
            'Dimensions' => [16, 16],
        ],
        'favicon-32x32.png' => [
            'RelName' => 'Favicon32x32',
            'Handler' => 'copyImage',
            'Size'    => 'width="32" height="32"',
            'Dimensions' => [32, 32],
        ],
        'safari-pinned-tab.svg' => [
            'RelName' => 'SafariPinnedTab',
            'Handler' => 'copyFile',
            'Size'    => 'width="240" height="240"',
        ],
        'apple-touch-icon.png' => [
            'RelName' => 'AppleTouchIcon',
            'Handler' => 'copyImage',
            'Size'    => 'width="180" height="180"',
            'Dimensions' => [180, 180],
        ],
        'android-chrome-192x192.png' => [
            'RelName' => 'AndroidChrome192x192',
            'Handler' => 'copyImage',
            'Size'    => 'width="192" height="192"',
            'Dimensions' => [192, 192],
        ],
        'android-chrome-256x256.png' => [
            'RelName' => 'AndroidChrome256x256',
            'Handler' => 'copyImage',
            'Size'    => 'width="256" height="256"',
            'Dimensions' => [256, 256],
        ],
        'android-chrome-384x384.png' => [
            'RelName' => 'AndroidChrome384x384',
            'Handler' => 'copyImage',
            'Size'    => 'width="384" height="384"',
            'Dimensions' => [384, 384],
        ],
        'mstile-150x150.png' => [
            'RelName' => 'MSTile150x150',
            'Handler' => 'copyImage',
            'Size'    => 'width="270" height="270"',
            'Dimensions' => [270, 270],
        ],
        'browserconfig.xml' => [
            'RelName' => 'BrowserConfig',
            'Handler' => 'handleMSApplication',
            'Rows'    => 10,
        ],
        'site.webmanifest' => [
            'RelName' => 'Manifest',
            'Handler' => 'handleManifest',
            'Rows'    => 20,
        ],
    ];

    private static $owns = [
        'FaviconArchiveZip',
        'SourceFaviconImage',
    ];

    public function updateCMSFields(FieldList $fields)
    {
        $fields->removeByName([
            'FaviconArchiveZip',
            'SourceFaviconImage',
            'FaviconGenerationMode',
            'AutoGenerateFromSource',
            'FaviconManifestThemeColour',
            'FaviconMSAppTileColour',
            'FaviconMaskIconColour',
            'Favicon',
            'Favicon16x16',
            'Favicon32x32',
            'AndroidChrome192x192',
            'AndroidChrome256x256',
            'AndroidChrome384x384',
            'AppleTouchIcon',
            'MSTile150x150',
            'SafariPinnedTab',
            'BrowserConfig',
            'Manifest',
        ]);

        $faviconFields = $this->buildEnhancedFaviconFields();
        
        $fields->addFieldsToTab('Root.Favicon', [
            HeaderField::create('FaviconHeader', 'Favicon Settings')
                ->setHeadingLevel(3),
        ]);

        foreach ($faviconFields as $field) {
            $fields->addFieldToTab('Root.Favicon', $field);
        }
    }

    public function onBeforeWrite()
    {
        $isModeChanged = $this->owner->isChanged('FaviconGenerationMode');
        $currentMode = $this->owner->FaviconGenerationMode;

        if (
            $this->owner->isChanged('FaviconArchiveZipID') ||
            ($isModeChanged && $currentMode === 'zip')
        ) {
            $this->clearAllExistingIconFiles();
            $this->rePopulatingAllIconFiles();
        } elseif (
            ($this->owner->isChanged('SourceFaviconImageID') && $this->owner->AutoGenerateFromSource) ||
            ($isModeChanged && $currentMode === 'single_image')
            ) {
            $this->generateFaviconsFromSource();
        }
    }

    /**
     * @return string
     */
    public function getMaskIconColour()
    {
        if ($this->owner->FaviconMaskIconColour) {
            return (string) $this->owner->FaviconMaskIconColour;
        }

        $defaults = $this->owner->config()->get('defaults');
        return $defaults['FaviconMaskIconColour'] ?? '';
    }

    /**
     * Build enhanced favicon upload fields with ZIP and single image options
     */
    private function buildEnhancedFaviconFields()
    {
        $fields = [];
        $this->owner->flushCache();
        $this->makeFileStystemReadyForProcessingFaviconPackage();

        // Generation mode selector
        $fields[] = DropdownField::create(
            'FaviconGenerationMode',
            'Favicon Generation Method',
            [
                'zip' => 'Upload ZIP file from favicon generator',
                'single_image' => 'Upload single image and auto-generate all sizes'
            ]
        )->setDescription('Choose how you want to provide favicon files');

        $zipFields = $this->buildZipUploadFields();
        $fields[] = Wrapper::create($zipFields)
            ->displayIf('FaviconGenerationMode')->isEqualTo('zip')->end();

        $singleImageFields = $this->buildSingleImageFields();
        $fields[] = Wrapper::create($singleImageFields)
            ->displayIf('FaviconGenerationMode')->isEqualTo('single_image')->end();

        $colorFields = $this->buildColorFields();
        foreach ($colorFields as $field) {
            $fields[] = $field;
        }

        $iconFields = $this->buildIconFilesReadonly();
        foreach ($iconFields as $field) {
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Build ZIP upload fields
     */
    private function buildZipUploadFields(): array
    {
        $generalMessage = <<<'HTML'
<div class="message">
    The uploaded file should be the ZIP file produced by a favicon generator tool (preferably
    <a href="https://realfavicongenerator.net/" target="_blank">realfavicongenerator.net</a>). If the generator tool
    asks for the path relative to the webroot where the generated files will be stored, you can leave it blank or enter
    a dummy path (e.g. /a/path/i/don't/know). As CMS will automatically correct it.
</div>
HTML;

        $cautionMessage = <<<'HTML'
<div class="message bad">
    Caution: Re-uploading or replacing this ZIP file will delete files from the old ZIP file, so make sure the new ZIP
    file contains a complete set of files from the generator.
</div>
HTML;

        $zipFileDescription = <<<'HTML'
<div class="message warning">
    The names of the files in the ZIP need to be exactly as follows:
    <ul>
HTML;
        foreach (array_keys(self::$file_to_handler_mapping) as $fileName) {
            $zipFileDescription .= '<li>' . $fileName . '</li>';
        }
        $zipFileDescription .= <<<'HTML'
    </ul>
    Note: At least ONE of <b>android-chrome-256x256.png</b> and <b>android-chrome-384x384.png</b> must be included in
    the ZIP file.
</div>
HTML;

        $fields = [];
        $fields[] = LiteralField::create('FaviconGeneralMessage', $generalMessage);
        $fields[] = LiteralField::create('FaviconOperationCaution', $cautionMessage);
        $fields[] = UploadField::create('FaviconArchiveZip', 'Favicon ZIP file')
            ->setDescription($zipFileDescription)
            ->setAllowedMaxFileNumber(1)
            ->setAllowedExtensions(['zip'])
            ->setFolderName($this->getPackageFolderPath());

        return $fields;
    }

    /**
     * Build single image upload fields
     */
    private function buildSingleImageFields(): array
    {
        $imageMessage = <<<'HTML'
            <div class="message">
                Upload a high-resolution PNG, JPG, or SVG image (minimum 512x512px recommended) and we'll automatically
                generate all required favicon sizes and formats using the server's image processing capabilities.
            </div>
        HTML;

        $fields = [];
        $fields[] = LiteralField::create('FaviconImageMessage', $imageMessage);

        $fields[] = UploadField::create('SourceFaviconImage', 'Source Favicon Image')
            ->setAllowedMaxFileNumber(1)
            ->setAllowedExtensions(['png', 'jpg', 'jpeg', 'svg'])
            ->setFolderName($this->getIconsFolderPath())
            ->setDescription('Upload a square image, minimum 512x512px for best results');

        $fields[] = CheckboxField::create('AutoGenerateFromSource', 'Auto-generate when image changes')
            ->setDescription('Automatically create all favicon variants when you upload a new source image');

        return $fields;
    }

    /**
     * Build color configuration fields
     */
    private function buildColorFields(): array
    {
        $colourFieldsDescription = <<<'HTML'
            <div class="message">
                For the fields below, enter the same values that were used when the favicon ZIP file was being generated. These can
                usually be found in one of the files (e.g the browserconfig.xml) or in the code snippet produced by the generator.
            </div>
        HTML;

        $fields = [];
        $fields[] = LiteralField::create('ColourFieldsDescription', $colourFieldsDescription);
        $fields[] = TextField::create('FaviconManifestThemeColour', 'Theme colour')
            ->setAttribute('placeholder', 'start with "#"')
            ->setDescription('"#ffffff" is the default value from realfavicongenerator.net');
        $fields[] = TextField::create('FaviconMSAppTileColour', 'MS application tile colour')
            ->setAttribute('placeholder', 'start with "#"')
            ->setDescription('"#174a5b" is the default value from realfavicongenerator.net');
        $fields[] = TextField::create('FaviconMaskIconColour', 'Mask icon colour')
            ->setAttribute('placeholder', 'start with "#"')
            ->setDescription('"#a2b7bd" is the default value from realfavicongenerator.net');

        return $fields;
    }

    /**
     * Generate favicons from a single source image
     */
    private function generateFaviconsFromSource()
    {
        $sourceImage = $this->owner->SourceFaviconImage();
        if (!$sourceImage || !$sourceImage->exists()) {
            return;
        }

        $this->clearAllExistingIconFiles();

        try {
            // Check available image processing libraries
            if (extension_loaded('imagick')) {
                $this->generateWithImageMagick($sourceImage);
            } elseif (extension_loaded('gd')) {
                $this->generateWithGD($sourceImage);
            } else {
                throw new Exception('No image processing extension available (ImageMagick or GD required)');
            }

            // Generate manifest and browserconfig files
            $this->generateManifestFile();
            $this->generateBrowserConfigFile();

        } catch (Exception $e) {
            user_error('Favicon generation failed: ' . $e->getMessage(), E_USER_WARNING);
        }
    }

    /**
     * Generate favicons using ImageMagick
     */
    private function generateWithImageMagick($sourceImage)
    {
        $sourcePath = $sourceImage->getFullPath();

        foreach (self::$file_to_handler_mapping as $filename => $config) {
            if (!isset($config['Dimensions'])) {
                continue;
            }

            list($width, $height) = $config['Dimensions'];
            $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $filename;

            $imagick = new Imagick($sourcePath);
            $imagick->resizeImage($width, $height, Imagick::FILTER_LANCZOS, 1);

            if (pathinfo($filename, PATHINFO_EXTENSION) === 'ico') {
                $imagick->setImageFormat('ico');
            } else {
                $imagick->setImageFormat('png');
                // Ensure transparency is preserved
                $imagick->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
                $imagick->setImageBackgroundColor(new \ImagickPixel('transparent'));
            }

            $imagick->writeImage($tempPath);
            $imagick->clear();

            // Create File record and associate
            $file = $this->syncTmpFileIntoFile($filename);
            $file->copyVersionToStage(Versioned::DRAFT, Versioned::LIVE);

            $relationID = $config['RelName'] . 'ID';
            $this->owner->{$relationID} = $file->ID;
        }

        // Generate SVG for Safari pinned tab
        $this->generateSafariSVG($sourceImage);
    }

    /**
     * Generate favicons using GD
     */
    private function generateWithGD($sourceImage)
    {
        $sourcePath = $sourceImage->getFullPath();
        $sourceInfo = getimagesize($sourcePath);

        // Create source image resource
        switch ($sourceInfo[2]) {
            case IMAGETYPE_PNG:
                $source = imagecreatefrompng($sourcePath);
                break;
            case IMAGETYPE_JPEG:
                $source = imagecreatefromjpeg($sourcePath);
                break;
            default:
                throw new Exception('Unsupported source image format for GD. Please use PNG or JPEG.');
        }

        foreach (self::$file_to_handler_mapping as $filename => $config) {
            if (!isset($config['Dimensions'])) {
                continue;
            }

            list($width, $height) = $config['Dimensions'];
            $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $filename;

            // Create new image
            $newImage = imagecreatetruecolor($width, $height);

            imagealphablending($newImage, false);
            imagesavealpha($newImage, true);
            $transparent = imagecolorallocatealpha($newImage, 0, 0, 0, 127);
            imagefill($newImage, 0, 0, $transparent);

            imagecopyresampled($newImage, $source, 0, 0, 0, 0, $width, $height, $sourceInfo[0], $sourceInfo[1]);

            imagepng($newImage, $tempPath);
            imagedestroy($newImage);

            $file = $this->syncTmpFileIntoFile($filename);
            $file->copyVersionToStage(Versioned::DRAFT, Versioned::LIVE);

            $relationID = $config['RelName'] . 'ID';
            $this->owner->{$relationID} = $file->ID;
        }

        imagedestroy($source);
        $this->generateSafariSVG($sourceImage);
    }

    /**
     * Generate Safari SVG pinned-tab icon
     */
    private function generateSafariSVG($sourceImage)
    {
        $tmpSvg = sys_get_temp_dir() . '/safari-pinned-tab.svg';

        if (
            $sourceImage &&
            $sourceImage->exists() &&
            strtolower($sourceImage->getExtension()) === 'svg'
        ) {
            copy($sourceImage->getFullPath(), $tmpSvg);
        } else {
            $title = trim($this->owner->Title ?: 'Website');
            $words = preg_split('/\s+/', $title);
            $initials = '';
            foreach ($words as $w) {
                $initials .= strtoupper($w[0] ?? '');
            }
            $initials = htmlspecialchars($initials ?: strtoupper($title[0]), ENT_XML1 | ENT_COMPAT, 'UTF-8');

            $bgColor = '#ffffff';
            $textColor = $this->getContrastYIQ($bgColor);

            $svg = <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="240" height="240" viewBox="0 0 240 240">
  <rect width="240" height="240" fill="{$bgColor}"/>
  <text x="50%" y="50%"
        dominant-baseline="middle"
        text-anchor="middle"
        font-family="Helvetica, Arial, sans-serif"
        font-size="96"
        font-weight="bold"
        fill="{$textColor}">
    {$initials}
  </text>
</svg>
SVG;
            file_put_contents($tmpSvg, $svg);
        }

        /* Persist file like the other favicons */
        $file = $this->syncTmpFileIntoFile('safari-pinned-tab.svg');
        $file->copyVersionToStage(Versioned::DRAFT, Versioned::LIVE);
        $this->owner->SafariPinnedTabID = $file->ID;
    }

    /**
     * Returns either '#000000' or '#FFFFFF' depending on which has better contrast with the given hex color
     */
    private function getContrastYIQ($hexcolor)
    {
        $hexcolor = ltrim($hexcolor, '#');
        if (strlen($hexcolor) === 3) {
            $hexcolor = $hexcolor[0].$hexcolor[0].$hexcolor[1].$hexcolor[1].$hexcolor[2].$hexcolor[2];
        }
        $r = hexdec(substr($hexcolor,0,2));
        $g = hexdec(substr($hexcolor,2,2));
        $b = hexdec(substr($hexcolor,4,2));
        $yiq = (($r*299)+($g*587)+($b*114))/1000;
        return ($yiq >= 128) ? '#000000' : '#FFFFFF';
    }

    /**
     * Generate manifest.json file
     */
    private function generateManifestFile()
    {
        $manifest = [
            'name' => $this->owner->Title ?: 'Website',
            'short_name' => $this->owner->Title ?: 'Site',
            'icons' => [],
            'theme_color' => $this->owner->FaviconManifestThemeColour ?: '#ffffff',
            'background_color' => '#ffffff',
            'display' => 'standalone'
        ];

        // Add icon entries
        $iconMappings = [
            'AndroidChrome192x192' => ['android-chrome-192x192.png', '192x192'],
            'AndroidChrome256x256' => ['android-chrome-256x256.png', '256x256'],
            'AndroidChrome384x384' => ['android-chrome-384x384.png', '384x384'],
        ];

        foreach ($iconMappings as $relation => $data) {
            list($filename, $size) = $data;
            $icon = $this->owner->{$relation}();
            if ($icon && $icon->exists()) {
                $manifest['icons'][] = [
                    'src' => '/' . ASSETS_DIR . '/' . $this->getIconsFolderPath() . '/' . $filename,
                    'sizes' => $size,
                    'type' => 'image/png'
                ];
            }
        }

        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'site.webmanifest';
        file_put_contents($tempPath, $manifestJson);

        $file = $this->syncTmpFileIntoFile('site.webmanifest');

        if ($file->ID === 0) {
            $file->write();
        }
        $file->copyVersionToStage(Versioned::DRAFT, Versioned::LIVE);
        $this->owner->ManifestID = $file->ID;
    }

    /**
     * Generate browserconfig.xml file
     */
    private function generateBrowserConfigFile()
    {
        $tileColor = $this->owner->FaviconMSAppTileColour ?: '#da532c';
        $assetsPath = ASSETS_DIR . '/' . $this->getIconsFolderPath();

        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<browserconfig>
    <msapplication>
        <tile>
            <square150x150logo src="/{$assetsPath}/mstile-150x150.png"/>
            <TileColor>{$tileColor}</TileColor>
        </tile>
    </msapplication>
</browserconfig>
XML;

        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'browserconfig.xml';
        file_put_contents($tempPath, $xml);

        $file = $this->syncTmpFileIntoFile('browserconfig.xml');
        $file->copyVersionToStage(Versioned::DRAFT, Versioned::LIVE);
        $this->owner->BrowserConfigID = $file->ID;
    }

    private function buildIconFilesReadonly(): array
    {
        $fields = [];
        foreach (self::$file_to_handler_mapping as $fileName => $handleConfig) {
            $relation = $handleConfig['RelName'];
            $file     = $this->owner->{$relation};
            if ($file && $file->exists()) {
                if (is_a($file, Image::class) || mb_strtolower($file->getExtension()) === 'svg') {
                    $imgSrc            = $file->Link() . '?v=' . $file->ID . '_' . $file->Version;
                    $imgAlt            = $file->Name;
                    $sizeAttr          = $handleConfig['Size'] ?? '';
                    $svgPresentAsImage = <<<HTML
<div id="Form_EditForm_{$relation}_Holder" class="form-group field readonly ">
<label for="Form_EditForm_{$relation}" id="title-Form_EditForm_{$relation}" class="form__field-label">{$fileName}</label>
<div class="form__field-holder">
    <p id="Form_EditForm_{$relation}" class="form-control-static readonly " aria-labelledby="title-Form_EditForm_{$relation}">
        <img src="{$imgSrc}" alt="{$imgAlt}" {$sizeAttr}>
    </p>
</div>
</div>
HTML;

                    $fields[] = LiteralField::create($relation . '_readonly', $svgPresentAsImage)
                        ->setTitle($fileName);
                } else {
                    $content  = @$file->getString();
                    $fields[] = TextareaField::create($relation . '_disabled', $fileName, $content)
                        ->setRows($handleConfig['Rows'] ?? 5)
                        ->performDisabledTransformation();
                }
            }
        }

        return $fields;
    }

    /**
     * Called from onBeforeWrite() hook above.
     */
    private function clearAllExistingIconFiles()
    {
        // ignore these as they are user uploaded files and not generated by the system
        $ignore = ['FaviconArchiveZip', 'SourceFaviconImage'];

        foreach (self::$has_one as $fileRelationName => $fileType) {
            if (in_array($fileRelationName, $ignore, true)) {
                continue;
            }
            $file = $this->owner->{$fileRelationName}();
            if ($file && $file->exists()) {
                $file->doArchive();
                $file->delete();
            }
            $this->owner->{$fileRelationName . 'ID'} = 0;
        }
    }

    /**
     * Called from onBeforeWrite() hook above.
     */
    private function rePopulatingAllIconFiles()
    {
        $file = File::get_by_id($this->owner->FaviconArchiveZipID);
        if ($file && $file->exists()) {
            $fullPath = $file->getFullPath();

            $zipHandler = new ZipArchive();
            if ($zipHandler->open($fullPath) === true) {
                $destination = ASSETS_PATH . DIRECTORY_SEPARATOR . $this->getIconsFolderPath();
                for ($i = 0; $i < $zipHandler->numFiles; ++$i) {
                    $filename = $zipHandler->getNameIndex($i);
                    $fileinfo = pathinfo($filename);

                    if (array_key_exists($fileinfo['basename'], self::$file_to_handler_mapping)) {
                        if (
                            self::$file_to_handler_mapping[$fileinfo['basename']]['Handler']    === 'copyImage'
                            || self::$file_to_handler_mapping[$fileinfo['basename']]['Handler'] === 'copyFile'
                        ) {
                            $target = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $fileinfo['basename'];
                            copy('zip://' . $fullPath . '#' . $filename, $target);
                            $convertedFileName = $fileinfo['basename'];
                        } else {
                            $handleFunc        = self::$file_to_handler_mapping[$fileinfo['basename']]['Handler'];
                            $convertedFileName = $this->{$handleFunc}($zipHandler, $filename, $this->getIconsFolderPath());
                        }

                        $file = $this->syncTmpFileIntoFile($convertedFileName);
                        $file->copyVersionToStage(Versioned::DRAFT, Versioned::LIVE);

                        $fileNameID                 = self::$file_to_handler_mapping[$fileinfo['basename']]['RelName'] . 'ID';
                        $this->owner->{$fileNameID} = $file->ID;
                    }
                }
                $zipHandler->close();
            }
        }
    }

    /**
     * Mimic a upload process so as to keep the File record created from the physical file copied into the AssetStore
     */
    private function syncTmpFileIntoFile($fileName)
    {
        $fileClass = File::get_class_for_file_extension(
            File::get_file_extension($fileName)
        );
        $file   = Injector::inst()->create($fileClass);
        $upload = Upload::create();
        $upload->getValidator()->setAllowedExtensions(['ico', 'png', 'svg', 'json', 'xml']);
        Upload_Validator::config()->set('use_is_uploaded_file', false);
        $tmpFile = [
            'name'     => $fileName,
            'error'    => null,
            'size'     => 1,
            'tmp_name' => sys_get_temp_dir() . DIRECTORY_SEPARATOR . $fileName,
        ];
        $upload->loadIntoFile($tmpFile, $file, $this->getIconsFolderPath());

        return $upload->getFile();
    }

    private function handleMSApplication($zipHandler, $zipPath, $destPath)
    {
        $fp       = $zipHandler->getStream($zipPath);
        $contents = '';
        if ($fp) {
            while (!feof($fp)) {
                $contents .= fread($fp, 2);
            }
        }
        fclose($fp);

        $parsedXML = new SimpleXMLElement($contents);
        $src = explode('/', (string) $parsedXML->msapplication->tile->square150x150logo->attributes()->src);
        $alteredSrc = '/' . ASSETS_DIR . '/' . $destPath . '/' . end($src);
        $parsedXML->msapplication->tile->square150x150logo->attributes()->src = $alteredSrc;

        $tmpTarget = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'browserconfig.xml';
        $browserconfig = fopen($tmpTarget, 'w');
        if ($browserconfig) {
            fwrite($browserconfig, $parsedXML->asXML());
            fclose($browserconfig);
        }

        if (isset($parsedXML->msapplication->tile->TileColor)) {
            $this->owner->FaviconMSAppTileColour = (string) $parsedXML->msapplication->tile->TileColor;
        }

        return 'browserconfig.xml';
    }

    private function handleManifest($zipHandler, $zipPath, $destPath)
    {
        $contents = '';
        $fp = $zipHandler->getStream($zipPath);
        if ($fp) {
            while (!feof($fp)) {
                $contents .= fread($fp, 2);
            }
        }
        fclose($fp);

        if ($contents) {
            $altered = $contents = json_decode($contents, true);
            if (isset($contents['icons']) && is_array($contents['icons'])) {
                foreach ($contents['icons'] as $index => $icon) {
                    if (isset($icon['src'])) {
                        $segments = explode('/', $icon['src']);
                        $altered['icons'][$index]['src'] = '/' . ASSETS_DIR . '/' . $destPath . '/' . end($segments);
                    }
                }
            }

            $tmpTarget = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'manifest.json';
            $manifest = fopen($tmpTarget, 'w');
            if ($manifest) {
                fwrite($manifest, json_encode($altered, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                fclose($manifest);
            }

            if (isset($contents['theme_color'])) {
                $this->owner->FaviconManifestThemeColour = $contents['theme_color'];
            }
        }

        return 'manifest.json';
    }

    /**
     * @throws ValidationException
     */
    private function makeFileStystemReadyForProcessingFaviconPackage()
    {
        Folder::find_or_make($this->getIconsFolderPath());

        // make sure the physical folder is created
        if (!file_exists(ASSETS_PATH . DIRECTORY_SEPARATOR . $this->getIconsFolderPath())) {
            Filesystem::makeFolder(ASSETS_PATH . DIRECTORY_SEPARATOR . $this->getIconsFolderPath());
        }

        $archivesFolder = Folder::find_or_make($this->getPackageFolderPath());
        // We make the folder that store the package file protected and not viewable from anyone
        if ($archivesFolder->CanViewType !== 'OnlyTheseUsers') {
            $archivesFolder->CanViewType = 'OnlyTheseUsers';
            $archivesFolder->write();
            $archivesFolder->copyVersionToStage(Versioned::DRAFT, Versioned::LIVE);
        }
    }

    /**
     * @return string
     */
    private function getIconsFolderPath()
    {
        return 'favicons' . DIRECTORY_SEPARATOR . 'site' . (string) $this->owner->ID;
    }

    /**
     * @return string
     */
    private function getPackageFolderPath()
    {
        $iconsFolderPath = $this->getIconsFolderPath();
        return $iconsFolderPath . DIRECTORY_SEPARATOR . 'archives';
    }
}