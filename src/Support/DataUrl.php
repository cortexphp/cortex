<?php

declare(strict_types=1);

namespace Cortex\Support;

use Stringable;
use InvalidArgumentException;

readonly class DataUrl implements Stringable
{
    /**
     * @param array<string, string> $parameters
     */
    public function __construct(
        public string $mediaType,
        public array $parameters,
        public bool $isBase64,
        public string $data,
    ) {}

    /**
     * Get the media type
     */
    public function getMediaType(): string
    {
        return $this->mediaType;
    }

    /**
     * Get the main type (part before the slash)
     */
    public function getType(): string
    {
        $parts = explode('/', $this->mediaType, 2);

        return $parts[0];
    }

    /**
     * Get the subtype (part after the slash)
     */
    public function getSubtype(): string
    {
        $parts = explode('/', $this->mediaType, 2);

        return $parts[1] ?? '';
    }

    /**
     * Get all parameters
     *
     * @return array<string, string>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Get a specific parameter value
     */
    public function getParameter(string $name, ?string $default = null): ?string
    {
        return $this->parameters[$name] ?? $default;
    }

    /**
     * Check if the data is base64 encoded
     */
    public function isBase64(): bool
    {
        return $this->isBase64;
    }

    /**
     * Get the raw data (still encoded if base64)
     */
    public function getRawData(): string
    {
        return $this->data;
    }

    /**
     * Get the decoded data
     */
    public function getData(): string
    {
        if ($this->isBase64) {
            $decoded = base64_decode($this->data, true);

            if ($decoded === false) {
                throw new InvalidArgumentException('Invalid base64 data');
            }

            return $decoded;
        }

        // URL decode the data
        return urldecode($this->data);
    }

    /**
     * Get the charset parameter (convenience method)
     */
    public function getCharset(): ?string
    {
        return $this->getParameter('charset');
    }

    /**
     * Convert back to a data URL string
     */
    public function toString(): string
    {
        $url = 'data:';

        // Add media type
        $url .= $this->mediaType;

        // Add parameters
        foreach ($this->parameters as $key => $value) {
            $url .= sprintf(';%s=%s', $key, $value);
        }

        // Add base64 indicator if needed
        if ($this->isBase64) {
            $url .= ';base64';
        }

        // Add data
        $url .= ',' . $this->data;

        return $url;
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * Parse a data URL according to RFC 2397
     *
     * @param string $dataUrl The data URL to parse
     *
     * @throws \InvalidArgumentException If the URL is not a valid data URL
     */
    public static function parse(string $dataUrl): self
    {
        if (! str_starts_with($dataUrl, 'data:')) {
            throw new InvalidArgumentException('Invalid data URL: must start with "data:"');
        }

        // Remove the "data:" prefix
        $content = substr($dataUrl, 5);

        // Find the comma that separates metadata from data
        $commaPos = strpos($content, ',');

        if ($commaPos === false) {
            throw new InvalidArgumentException('Invalid data URL: missing comma separator');
        }

        $metadata = substr($content, 0, $commaPos);
        $data = substr($content, $commaPos + 1);

        // Parse metadata
        $mediaType = 'text/plain';
        $parameters = [
            'charset' => 'US-ASCII',
        ];
        $isBase64 = false;

        if ($metadata !== '' && $metadata !== '0') {
            // Check for base64 encoding
            if (str_ends_with($metadata, ';base64')) {
                $isBase64 = true;
                $metadata = substr($metadata, 0, -7); // Remove ";base64"
            }

            // Parse media type and parameters
            if ($metadata !== '' && $metadata !== '0') {
                $parts = explode(';', $metadata);

                // First part is the media type (if not empty)
                if ($parts[0] !== '') {
                    $mediaType = $parts[0];
                    $parameters = []; // Clear default charset if media type is specified
                }

                // Remaining parts are parameters
                $counter = count($parts);

                // Remaining parts are parameters
                for ($i = 1; $i < $counter; $i++) {
                    $param = $parts[$i];

                    if (str_contains($param, '=')) {
                        [$key, $value] = explode('=', $param, 2);
                        $parameters[trim($key)] = trim($value);
                    }
                }
            }
        }

        return new self($mediaType, $parameters, $isBase64, $data);
    }

    /**
     * Create a data URL from raw data
     *
     * @param array<string, string> $parameters
     */
    public static function create(
        string $data,
        string $mediaType = 'text/plain',
        array $parameters = [],
        bool $base64Encode = false,
    ): self {
        // Encode the data
        if ($base64Encode) {
            $encodedData = base64_encode($data);
        } else {
            // URL encode characters that are not safe for data URLs
            // According to MDN and RFC 3986, reserved characters must be percent-encoded
            // Safe characters: alphanumeric and unreserved punctuation
            $encodedData = '';

            for ($i = 0; $i < strlen($data); $i++) {
                $char = $data[$i];
                $ord = ord($char);

                // Safe unreserved characters: ALPHA / DIGIT / "-" / "." / "_" / "~"
                if (($ord >= 65 && $ord <= 90) ||   // A-Z
                    ($ord >= 97 && $ord <= 122) ||  // a-z
                    ($ord >= 48 && $ord <= 57) ||   // 0-9
                    in_array($char, ['-', '_', '.', '~'], true)) {
                    $encodedData .= $char;
                } else {
                    // Encode all other characters including reserved ones and spaces
                    $encodedData .= '%' . strtoupper(str_pad(dechex($ord), 2, '0', STR_PAD_LEFT));
                }
            }
        }

        return new self($mediaType, $parameters, $base64Encode, $encodedData);
    }
}
