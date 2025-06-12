<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

use Override;
use Cortex\Support\Utils;
use Cortex\Exceptions\GenericException;

readonly class FileContent extends AbstractContent
{
    public function __construct(
        public string $urlOrBase64,
        public ?string $mimeType = null,
    ) {
        if ($this->isUrl() === false && $this->variables() === [] && $this->mimeType === null) {
            throw new GenericException('Mime type is required for non-URL files.');
        }
    }

    /**
     * Check if the file is a URL.
     */
    public function isUrl(): bool
    {
        return filter_var($this->urlOrBase64, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Check if the file is base64 encoded.
     */
    public function isBase64(): bool
    {
        if (str_starts_with($this->urlOrBase64, 'data:')) {
            return true;
        }

        $decoded = base64_decode(
            (string) preg_replace('/^data:.*;base64,/', '', $this->urlOrBase64),
            true,
        );

        if ($decoded === false) {
            return false;
        }

        return base64_encode($decoded) === $this->urlOrBase64;
    }

    /**
     * Convert the file to a base64 encoded string.
     */
    public function toBase64(bool $withPrefix = true): string
    {
        if ($this->isUrl()) {
            $fileData = file_get_contents($this->urlOrBase64);

            if ($fileData === false) {
                throw new GenericException('Failed to fetch file from URL: ' . $this->urlOrBase64);
            }

            if (! $withPrefix) {
                return base64_encode($fileData);
            }

            return sprintf('data:%s;base64,%s', $this->getMimeType(), base64_encode($fileData));
        }

        return $this->urlOrBase64;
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

    #[Override]
    public function variables(): array
    {
        return Utils::findVariables($this->urlOrBase64);
    }

    #[Override]
    public function replaceVariables(array $variables): self
    {
        return new self(Utils::replaceVariables($this->urlOrBase64, $variables), $this->mimeType);
    }

    public function getMimeType(): string
    {
        return $this->mimeType ?? $this->resolveMimeType();
    }

    protected function resolveMimeType(): string
    {
        if ($this->isUrl()) {
            $mimeType = mime_content_type($this->urlOrBase64);

            if ($mimeType === false) {
                throw new GenericException('Mime type could not be determined.');
            }

            return $mimeType;
        }

        if ($this->isBase64()) {
            // Try to extract mime type from data URI prefix if present
            if (preg_match('/^data:(.*?);base64,/', $this->urlOrBase64, $matches)) {
                $mimeType = $matches[1];

                if ($mimeType !== '') {
                    return $mimeType;
                }
            }

            $decoded = base64_decode(
                (string) preg_replace('/^data:.*;base64,/', '', $this->urlOrBase64),
                true,
            );

            if ($decoded === false) {
                throw new GenericException('Base64 data could not be decoded for mime type detection.');
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            if ($finfo === false) {
                throw new GenericException('Failed to open finfo for mime type detection.');
            }

            $mimeType = finfo_buffer($finfo, $decoded);
            finfo_close($finfo);

            if ($mimeType === false) {
                throw new GenericException('Mime type could not be determined.');
            }

            return $mimeType;
        }

        throw new GenericException('Mime type could not be determined.');
    }
}
