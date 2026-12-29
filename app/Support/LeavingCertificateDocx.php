<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Fills the school's own Word template (resources/docx/leaving-certificate.docx).
 *
 * The template holds ONE certificate with named fields such as {{name}} and {{adm_no}}.
 * For every learner the certificate is repeated on its own page, so the output keeps
 * the template's exact look: coat of arms, wording, page border and footer.
 */
class LeavingCertificateDocx
{
    private string $template;

    public function __construct(?string $template = null)
    {
        $this->template = $template ?? resource_path('docx/leaving-certificate.docx');
    }

    /**
     * @param  array<int, array<string, mixed>>  $certificates
     * @return string path of a temporary .docx file (delete it after sending)
     */
    public function build(array $certificates): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is needed to create certificates.');
        }
        if ($certificates === []) {
            throw new RuntimeException('There are no certificates to create.');
        }

        $zip = new ZipArchive();
        if ($zip->open($this->template) !== true) {
            throw new RuntimeException('The certificate template could not be opened.');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $bodyStart = $xml === false ? false : strpos($xml, '<w:body>');
        $sectionStart = $xml === false ? false : strrpos($xml, '<w:sectPr');
        if ($bodyStart === false || $sectionStart === false) {
            throw new RuntimeException('The certificate template is damaged.');
        }
        $bodyStart += strlen('<w:body>');

        $head = substr($xml, 0, $bodyStart);
        $block = substr($xml, $bodyStart, $sectionStart - $bodyStart); // one certificate
        $tail = substr($xml, $sectionStart);                           // page size, border, header, footer

        $pages = [];
        foreach (array_values($certificates) as $i => $certificate) {
            // The block starts with a page break. The first certificate must not.
            $page = $i === 0 ? str_replace('<w:pageBreakBefore/>', '', $block) : $block;
            $pages[] = strtr($page, $this->replacements($certificate));
        }

        // Temporary files go inside storage/, which is always writable (the system temp folder may not be).
        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir);
        $out = tempnam($dir, 'cert');
        copy($this->template, $out);

        $zip = new ZipArchive();
        if ($zip->open($out) !== true) {
            throw new RuntimeException('The certificate file could not be created.');
        }
        $zip->addFromString('word/document.xml', $head.implode('', $pages).$tail);
        $zip->close();

        return $out;
    }

    /** @return array<string, string> placeholder => XML-safe, upper-case text */
    private function replacements(array $c): array
    {
        [$dobDay, $dobOrd, $dobMonthYear] = $this->dateParts($c['dob'] ?? null);
        [$enrolDay, $enrolOrd, $enrolMonthYear] = $this->dateParts($c['enrolled'] ?? null);
        [$leftDay, $leftOrd, $leftMonthYear] = $this->dateParts($c['left'] ?? null);
        [$issueDay, $issueOrd, $issueMonthYear] = $this->dateParts($c['issued'] ?? null);

        $values = [
            'name' => $c['name'] ?? '',
            'adm_no' => $c['adm_no'] ?? '',
            'upi' => $c['upi'] ?? '',
            'assessment_no' => $c['assessment_no'] ?? '',
            'dob_day' => $dobDay, 'dob_ord' => $dobOrd, 'dob_monthyear' => $dobMonthYear,
            'school' => $c['school'] ?? '',
            'enrol_day' => $enrolDay, 'enrol_ord' => $enrolOrd, 'enrol_monthyear' => $enrolMonthYear,
            'grade_joined' => $c['grade_joined'] ?? '',
            'left_day' => $leftDay, 'left_ord' => $leftOrd, 'left_monthyear' => $leftMonthYear,
            'leaving_grade' => $c['leaving_grade'] ?? '',
            'course' => $c['course'] ?? '',
            'ability' => $c['ability'] ?? '',
            'conduct' => $c['conduct'] ?? '',
            'cocurricular' => $c['cocurricular'] ?? '',
            'principal' => $c['principal'] ?? '',
            'issue_day' => $issueDay, 'issue_ord' => $issueOrd, 'issue_monthyear' => $issueMonthYear,
        ];

        $out = [];
        foreach ($values as $key => $value) {
            // Remove characters Word cannot store, upper-case it like the printed template, make it XML-safe.
            $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);
            $out['{{'.$key.'}}'] = htmlspecialchars(mb_strtoupper($clean), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        }

        return $out;
    }

    /** "4", "TH", "JUNE 2011". The ordinal is its own field because the template prints it as a superscript. */
    private function dateParts(?CarbonInterface $date): array
    {
        if (! $date) {
            return ['', '', ''];
        }

        return [(string) $date->day, strtoupper($date->format('S')), strtoupper($date->format('F Y'))];
    }
}
