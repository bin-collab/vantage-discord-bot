<?php

namespace App\Services\AI;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

class DocumentChunkerService
{
    /**
     * Extract text (when uploaded) and split into searchable chunks.
     */
    public function indexDocument(KnowledgeDocument $document): int
    {
        try {
            $text = $this->extractContent($document);

            if (trim($text) === '') {
                throw new RuntimeException('文档内容为空，无法建立索引。');
            }

            $chunks = $this->splitIntoChunks($text);

            $document->chunks()->delete();

            foreach ($chunks as $index => $chunkText) {
                KnowledgeChunk::query()->create([
                    'document_id' => $document->getKey(),
                    'chunk_index' => $index,
                    'content' => $chunkText,
                    'metadata_json' => [
                        'title' => $document->title,
                        'version' => $document->version,
                        'file_type' => $document->file_type,
                    ],
                ]);
            }

            $document->forceFill([
                'raw_content' => $text,
                'processing_status' => 'indexed',
                'processing_error' => null,
            ])->save();

            return count($chunks);
        } catch (Throwable $exception) {
            $document->forceFill([
                'processing_status' => 'failed',
                'processing_error' => $exception->getMessage(),
            ])->save();

            throw $exception;
        }
    }

    /**
     * @return list<string>
     */
    public function splitIntoChunks(string $text, int $maxLength = 600, int $overlap = 80): array
    {
        $normalized = preg_replace("/\r\n|\r/", "\n", trim($text)) ?? '';
        $paragraphs = preg_split("/\n{2,}/", $normalized) ?: [$normalized];

        $chunks = [];
        $buffer = '';

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }

            if (mb_strlen($buffer) + mb_strlen($paragraph) + 2 <= $maxLength) {
                $buffer = $buffer === '' ? $paragraph : "{$buffer}\n\n{$paragraph}";

                continue;
            }

            if ($buffer !== '') {
                $chunks[] = $buffer;
                $tail = mb_substr($buffer, max(0, mb_strlen($buffer) - $overlap));
                $buffer = "{$tail}\n\n{$paragraph}";
            } else {
                $buffer = $paragraph;
            }

            while (mb_strlen($buffer) > $maxLength) {
                $chunks[] = mb_substr($buffer, 0, $maxLength);
                $buffer = mb_substr($buffer, max(1, $maxLength - $overlap));
            }
        }

        if (trim($buffer) !== '') {
            $chunks[] = trim($buffer);
        }

        return $chunks;
    }

    private function extractContent(KnowledgeDocument $document): string
    {
        if (filled($document->raw_content) && blank($document->file_path)) {
            return (string) $document->raw_content;
        }

        if (blank($document->file_path)) {
            return (string) ($document->raw_content ?? '');
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($document->file_path)) {
            if (filled($document->raw_content)) {
                return (string) $document->raw_content;
            }

            throw new RuntimeException("找不到已上传文件: {$document->file_path}");
        }

        $absolutePath = $disk->path($document->file_path);
        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'txt', 'md', 'markdown', 'csv' => (string) file_get_contents($absolutePath),
            'docx' => $this->extractDocxText($absolutePath),
            'pdf' => $this->extractPdfText($absolutePath),
            default => (string) file_get_contents($absolutePath),
        };
    }

    private function extractDocxText(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('无法打开 DOCX 文件。');
        }

        $xmlContent = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! is_string($xmlContent)) {
            throw new RuntimeException('DOCX 文件缺少 word/document.xml。');
        }

        $xml = simplexml_load_string($xmlContent);
        if ($xml === false) {
            throw new RuntimeException('DOCX XML 解析失败。');
        }

        $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $paragraphs = $xml->xpath('//w:body/w:p') ?: [];
        $lines = [];

        foreach ($paragraphs as $paragraph) {
            $texts = $paragraph->xpath('.//w:t') ?: [];
            $line = implode('', array_map(static fn ($node): string => (string) $node, $texts));
            if (trim($line) !== '') {
                $lines[] = trim($line);
            }
        }

        return implode("\n\n", $lines);
    }

    private function extractPdfText(string $path): string
    {
        try {
            $parser = new Parser;
            $pdf = $parser->parseFile($path);
            $text = trim($pdf->getText());
        } catch (Throwable $exception) {
            throw new RuntimeException('PDF 解析失败：'.$exception->getMessage(), 0, $exception);
        }

        // Normalize control characters and excessive blank lines.
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $text) ?? $text;
        $cleaned = trim(preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", "\r"], "\n", $cleaned)) ?? $cleaned);

        if ($cleaned === '') {
            throw new RuntimeException('该 PDF 未包含可提取的文本层（可能是扫描件或转曲图片），建议粘贴文本或上传 Markdown / DOCX 文件。');
        }

        return $cleaned;
    }
}
