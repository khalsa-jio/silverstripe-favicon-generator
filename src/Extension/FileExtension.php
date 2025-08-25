<?php

namespace KhalsaJio\FaviconGenerator\Extension;

use Exception;
use SilverStripe\Assets\Storage\AssetStore;
use SilverStripe\Assets\FileIDHelper\ParsedFileID;
use SilverStripe\Core\Extension;
use SilverStripe\Core\Injector\Injector;

class FileExtension extends Extension
{
    /**
     * A convenience function to get the actual path of the file from the server with default parameters
     */
    public function getFullPath(string $visibility = AssetStore::VISIBILITY_PROTECTED): string
    {
        $file = $this->getOwner();

        return self::resolvePathStrategy($file->Filename, $file->Hash, $file->Variant, $visibility);
    }

    /**
     * Protected and draft files are stored differently on the server on a hashed folder for security purposes.
     * This will try to find the actual path of the file.
     */
    public static function resolvePathStrategy(
        ?string $filename,
        ?string $hash,
        ?string $variant,
        string $visibility = AssetStore::VISIBILITY_PROTECTED
    ): string {
        $assetStore = Injector::inst()->get(AssetStore::class);

        $adapter = $visibility === AssetStore::VISIBILITY_PROTECTED
            ? $assetStore->getProtectedFilesystem()->getAdapter()
            : $assetStore->getPublicFilesystem()->getAdapter();

        $strategy = $visibility === AssetStore::VISIBILITY_PROTECTED
            ? $assetStore->getProtectedResolutionStrategy()
            : $assetStore->getPublicResolutionStrategy();

        $parsedFileID = new ParsedFileID($filename, $hash, $variant);

        try {
            $fileID = $strategy->buildFileID($parsedFileID);
        } catch (Exception $e) {
            $fileID = rtrim($filename, '\\/');
        }

        return $adapter->prefixPath($fileID);
    }
}