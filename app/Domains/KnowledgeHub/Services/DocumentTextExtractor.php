<?php

namespace App\Domains\KnowledgeHub\Services;

use DOMDocument;
use InvalidArgumentException;
use ZipArchive;

/**
 * Reads plain text from uploaded documents.
 */
class DocumentTextExtractor
{
    private const MAX_XML_BYTES = 10_000_000;

    /**
     * The uploaded file's content as text. Word (.docx) files are unpacked; other files are returned as they are.
     *
     * @throws InvalidArgumentException
     */
    public function extract(string $path, string $fileName, string $contents): string
    {
        return strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) === 'docx' ? $this->fromDocx($path, $contents) : $contents;
    }

    private function fromDocx(string $path, string $contents): string
    {
        $temporary = null;

        // Uploads may live on a remote disk, so unpack a local copy when the path is not a local file.
        if (! is_file($path)) {
            $temporary = (string) tempnam(sys_get_temp_dir(), 'docx');
            file_put_contents($temporary, $contents);
            $path = $temporary;
        }

        $zip = new ZipArchive;

        try {
            if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                throw new InvalidArgumentException('That Word file could not be opened. Please save it as .docx and upload it again.');
            }

            $details = $zip->statName('word/document.xml');
            $xml = $details !== false && $details['size'] <= self::MAX_XML_BYTES ? $zip->getFromName('word/document.xml') : false;
            $zip->close();

            $document = new DOMDocument;

            if ($xml === false || ! @$document->loadXML($xml, LIBXML_NONET)) {
                throw new InvalidArgumentException('We could not read text from that Word file. It may be too large or damaged.');
            }

            $paragraphs = [];

            foreach ($document->getElementsByTagNameNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'p') as $paragraph) {
                $text = trim($paragraph->textContent);

                if ($text !== '') {
                    $paragraphs[] = $text;
                }
            }

            if ($paragraphs === []) {
                throw new InvalidArgumentException('That Word file has no readable text.');
            }

            return implode("\n", $paragraphs);
        } finally {
            if ($temporary !== null) {
                @unlink($temporary);
            }
        }
    }
}
