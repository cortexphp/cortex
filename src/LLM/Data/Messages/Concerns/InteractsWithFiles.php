<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Concerns;

use Cortex\Support\Utils;
use Cortex\Support\DataUrl;
use Cortex\Exceptions\ContentException;

/**
 * @mixin \Cortex\LLM\Data\Messages\Content\AbstractContent
 */
trait InteractsWithFiles
{
    /**
     * Convert the file to a data URL.
     */
    public function toDataUrl(): DataUrl
    {
        if (Utils::isDataUrl($this->url)) {
            return DataUrl::parse($this->url);
        }

        if (Utils::isUrl($this->url)) {
            $fileData = file_get_contents($this->url);

            if ($fileData === false) {
                throw new ContentException('Failed to fetch file from URL: ' . $this->url);
            }

            return DataUrl::create($fileData, $this->getMimeType(), base64Encode: true);
        }

        throw new ContentException('Invalid file URL: ' . $this->url);
    }

    public function getMimeType(): string
    {
        return $this->mimeType ?? Utils::resolveMimeType($this->url);
    }

    /**
     * Determine if the file is an image.
     */
    public function isImage(): bool
    {
        return str_starts_with($this->getMimeType(), 'image/');
    }

    /**
     * Determine if the file is a PDF.
     */
    public function isPdf(): bool
    {
        return $this->getMimeType() === 'application/pdf';
    }

    public function __toString(): string
    {
        return $this->url;
    }
}
