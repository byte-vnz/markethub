<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class ContractTemplateService
{
    const SOURCE_SHA256 = '38eb9c85d161d98a7f32f213efbefa3b810e682b72d1a9d4352a70cc13b014fb';
    const V04_SHA256 = 'd1963eab708eefc59fcd686b8ad16fe5647bd0a12311f496cb60add7c0f454f0';

    const V04_FIELDS = [
        8 => 'lessee_full_name', 13 => 'citizenship', 15 => 'residential_address',
        18 => 'contact_number', 20 => 'government_id_type', 22 => 'government_id_number',
        25 => 'id_date_place_issued', 27 => 'helper_1', 29 => 'helper_2',
        33 => 'stall_code', 36 => 'stall_category', 39 => 'floor_area',
        42 => 'permitted_goods', 45 => 'rental_rate_sqm', 48 => 'daily_rental',
        50 => 'advance_rental', 52 => 'security_deposit', 54 => 'monthly_rental',
        57 => 'lease_period', 210 => 'lessor_identity', 211 => 'lessor_id_date_place_issued',
        212 => 'lessee_full_name', 213 => 'lessee_identity', 214 => 'id_date_place_issued',
    ];

    private const V04_LABELS = [
        7=>'FULL NAME OF LESSEE (LAST NAME, FIRST NAME, M.I.)', 10=>'CIVIL STATUS / GENDER',
        12=>'CITIZENSHIP', 14=>'PERMANENT RESIDENTIAL ADDRESS', 17=>'CONTACT NUMBER',
        19=>'VALID GOVERNMENT-ISSUED ID TYPE', 21=>'ID NUMBER', 24=>'DATE & PLACE ISSUED',
        26=>'REGISTERED HELPER(S) / IMMEDIATE FAMILY MEMBER(S) AUTHORIZED TO TEND STALL (MAX. 2)',
        32=>'STALL CODE', 35=>'STALL CATEGORY', 38=>'FLOOR AREA (SQ. METERS)', 40=>'LOCATION (INNER/CORNER)',
        41=>'AUTHORIZED LINE OF BUSINESS / PERMITTED GOODS (STRICTLY LIMITED HERETO)',
        44=>'BASE RATE PER SQ. METER', 47=>'DAILY STALL RENTAL', 49=>'ADVANCE RENTAL (2 MONTHS)',
        51=>'SECURITY DEPOSIT (1 MONTH)', 53=>'TOTAL MONTHLY RENTAL', 56=>'LEASE TERM & EFFECTIVITY',
        207=>'Competent Evidence of Identity', 208=>'Date/Place Issued',
    ];

    // Zero-based paragraph locations in the reviewed, immutable v02 source only.
    const FIELDS = [
        8 => 'lessee_full_name', 13 => 'citizenship', 15 => 'residential_address',
        18 => 'contact_number', 20 => 'government_id_type', 22 => 'government_id_number',
        25 => 'id_date_place_issued', 27 => 'helper_1', 29 => 'helper_2',
        33 => 'stall_code', 36 => 'stall_category', 39 => 'floor_area', 41 => 'lease_period',
        43 => 'permitted_goods', 46 => 'rental_rate_sqm', 49 => 'daily_rental',
        51 => 'daily_cusa', 53 => 'billing_basis', 55 => 'total_monthly_rental_cusa',
        57 => 'advance_rental', 59 => 'security_deposit', 61 => 'total_initial_payment',
        213 => 'lessor_identity', 214 => 'lessor_id_date_place_issued',
        215 => 'lessee_full_name', 216 => 'lessee_identity', 217 => 'id_date_place_issued',
    ];

    public function prepare(string $sourcePath, string $targetPath): array
    {
        $sourceHash = is_file($sourcePath) ? hash_file('sha256', $sourcePath) : false;
        if (!in_array($sourceHash, [self::SOURCE_SHA256, self::V04_SHA256], true)) {
            throw new RuntimeException('The contract source differs from the reviewed v02/v04 templates. Review and map a new version first.');
        }
        return $this->prepareMapped($sourcePath, $targetPath, $sourceHash === self::V04_SHA256);
    }

    public function prepareDefault(string $sourcePath, string $targetPath, ?int $billingDays = null): void
    {
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new RuntimeException('The configured lease DOCX is missing or unreadable.');
        }
        $this->prepareMapped($sourcePath, $targetPath, true, true, $billingDays);
    }

    private function prepareMapped(string $sourcePath, string $targetPath, bool $v04, bool $static = false, ?int $billingDays = null): array
    {
        $fields = $v04 ? self::V04_FIELDS : self::FIELDS;
        $xml = $this->readDocument($sourcePath, $static);
        $this->validateXml($xml, $static);
        if ($static && $billingDays !== null) {
            $fields[54] = 'recorded_period_rental';
        }
        $xml = $this->editParagraphs($xml, function ($paragraph, $index) use ($v04, $fields, $static, $billingDays) {
            if (isset($fields[$index])) {
                return $this->setValue($paragraph, '${'.$fields[$index].'}');
            }
            if ($index === 2) {
                return str_replace('SPPM-2026-11-01-C', '${contract_control_no}', $paragraph);
            }
            if ($static && $billingDays !== null && $index === 53) {
                return $this->setValue($paragraph, 'RECORDED '.$billingDays.'-DAY BASE RENT');
            }
            if ($v04 && $index === 40) {
                preg_match('/<w:pPr>.*?(<w:rPr>.*?<\/w:rPr>).*?<\/w:pPr>/s', $paragraph, $properties);
                $run = '<w:r>'.($properties[1] ?? '').'<w:t xml:space="preserve">: ${stall_location}</w:t></w:r>';
                return str_replace('</w:p>', $run.'</w:p>', $paragraph);
            }
            if ($index === 11) {
                return $this->setValue($paragraph, '[${civil_single}] Single  [${civil_married}] Married  ${gender}');
            }
            if ($index === ($v04 ? 61 : 64)) {
                return str_replace('_____ day of _____________, 2026', '${execution_day} day of ${execution_month}, ${execution_year}', $paragraph);
            }
            if (!$static && in_array($index, $v04 ? [5, 65, 209] : [5, 68, 212], true)) {
                return str_replace('HON. ART JOSEPH FRANCIS MERCADO', '${lessor_name}', $paragraph);
            }
            if ($index === ($v04 ? 79 : 82)) {
                return str_replace(['SPPM-2026', '-11-01-C'], ['${contract_control_no}', ''], $paragraph);
            }
            // Fixed sample notarial years are variable fields, not verified execution facts.
            if ($index === ($v04 ? 204 : 207)) {
                return str_replace(', 2026, personally appeared:', ', _____, personally appeared:', $paragraph);
            }
            if ($index === ($v04 ? 220 : 223)) {
                return str_replace('Series of 2026.', 'Series of _____.', $paragraph);
            }
            return $paragraph;
        });
        preg_match_all('/\$\{([a-z_0-9]+)\}/', $xml, $matches);
        $placeholders = array_values(array_unique($matches[1]));
        if ($static && (substr_count($xml, '${contract_control_no}') !== 2 ||
            array_diff(array_values($fields), $placeholders) ||
            array_diff(['execution_day', 'execution_month', 'execution_year'], $placeholders))) {
            throw new RuntimeException('The configured lease DOCX cannot be mapped as v04.');
        }
        $this->writeCopy($sourcePath, $targetPath, $xml);
        return ['source_checksum' => hash_file('sha256', $sourcePath), 'checksum' => hash_file('sha256', $targetPath), 'placeholders' => $placeholders];
    }

    public function readDocument(string $path, bool $requirePackage = false): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Unable to open the private DOCX document.');
        }
        try {
            if ($requirePackage && ($zip->locateName('[Content_Types].xml') === false ||
                $zip->locateName('_rels/.rels') === false)) {
                throw new RuntimeException('The configured lease DOCX package is incomplete.');
            }
            $xml = $zip->getFromName('word/document.xml');
            if ($xml === false || strlen($xml) > 5000000) {
                throw new RuntimeException('Invalid or oversized DOCX document XML.');
            }
            return $xml;
        } finally {
            $zip->close();
        }
    }

    public function validateXml(string $xml, bool $static = false): void
    {
        $prior = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument();
            if (stripos($xml, '<!DOCTYPE') !== false || !$document->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException('Invalid contract document XML.');
            }
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $paragraphs = $xpath->query('//w:p');
            if ($xpath->query('//w:tbl')->length !== 5 || $xpath->query('//w:gridSpan')->length !== 16 ||
                !in_array($paragraphs->length, $static ? [221] : [221, 224], true)) {
                throw new RuntimeException('The contract document structure differs from the reviewed template.');
            }
            if ($static) {
                foreach (self::V04_LABELS as $position=>$label) {
                    if (trim($paragraphs->item($position)->textContent) !== $label) {
                        throw new RuntimeException('The configured lease DOCX has incompatible v04 field positions.');
                    }
                }
                foreach (array_diff(array_keys(self::V04_FIELDS), [13,57]) as $position) {
                    if (trim($paragraphs->item($position)->textContent) !== '') {
                        throw new RuntimeException('A mapped blank field in the configured lease DOCX contains unexpected text.');
                    }
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prior);
        }
    }

    public function writeCopy(string $source, string $target, string $xml): void
    {
        $this->validateXml($xml);
        if (file_exists($target) || !is_dir(dirname($target))) {
            throw new RuntimeException('Contract destination must be a new file inside an existing private directory.');
        }
        $handle = fopen($target, 'x+b');
        if ($handle === false) {
            throw new RuntimeException('Unable to reserve the contract destination.');
        }
        $input = null;
        $zip = new ZipArchive();
        $opened = false;
        try {
            $input = fopen($source, 'rb');
            if ($input === false || stream_copy_to_stream($input, $handle) === false) {
                throw new RuntimeException('Unable to copy the contract source.');
            }
            fclose($handle);
            $opened = $zip->open($target) === true;
            if (!$opened || !$zip->addFromString('word/document.xml', $xml)) {
                throw new RuntimeException('Unable to write the contract document.');
            }
            $closed = $zip->close();
            $opened = false;
            if (!$closed) {
                throw new RuntimeException('Unable to finish the contract document.');
            }
        } catch (\Throwable $exception) {
            if ($opened) {
                $zip->close();
            }
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($target)) {
                unlink($target);
            }
            throw $exception;
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
        }
    }

    private function editParagraphs(string $xml, callable $edit): string
    {
        $index = 0;
        return preg_replace_callback('/<w:p\b[^>]*?(?:\/>|>.*?<\/w:p>)/s', function ($match) use ($edit, &$index) {
            return $edit($match[0], $index++);
        }, $xml);
    }

    private function setValue(string $paragraph, string $value): string
    {
        $value = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        if (preg_match('/<w:t\b[^>]*>/', $paragraph)) {
            return preg_replace_callback('/(<w:t\b[^>]*>).*?(<\/w:t>)/s', function ($match) use (&$value) {
                $replacement = $match[1].$value.$match[2];
                $value = '';
                return $replacement;
            }, $paragraph);
        }
        // Empty source fields have paragraph run properties but no text run to fill.
        preg_match('/<w:pPr>.*?(<w:rPr>.*?<\/w:rPr>).*?<\/w:pPr>/s', $paragraph, $properties);
        $run = '<w:r>'.($properties[1] ?? '').'<w:t xml:space="preserve">'.$value.'</w:t></w:r>';
        return str_replace('</w:p>', $run.'</w:p>', $paragraph);
    }
}
