<?php
require_once('../vendor/autoload.php');

use setasign\Fpdi\Tfpdf\Fpdi;
use setasign\Fpdi\FpdfTpl;
use setasign\Fpdi\PdfParser\StreamReader;

class PdfSplitter extends \setasign\Fpdi\Tfpdf\Fpdi
{
    protected $originalPdf;
    protected $sourceFile;
    protected $tplId;
    protected $separatedFiles = [];

    function __construct($sourceFilePath) {
        $this->sourceFile = $sourceFilePath;
        $this->originalPdf = new Fpdi();
    }

    function splitByPages() {
        $pageCount = $this->originalPdf->setSourceFile($this->sourceFile);
        $readerId = $this->originalPdf->getPdfReaderId($this->sourceFile); 
        $reader = $this->originalPdf->getPdfReader($readerId);

        $pagesByTotalCount = [];

        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
            $page = $reader->getPage($pageNo); 
            $content = $page->getContentStream(); 

            $regex = '/[Pp]age\s+([0-9]+)\s+of\s+([0-9]+)/';
            $totalPagesCount = null;

            if (preg_match($regex, $content, $matches)) {
                $totalPagesCount = (int)$matches[2];
            } else {
                // If no "page x of y" found, treat as single page
                $totalPagesCount = 1;
            }

            if (!isset($pagesByTotalCount[$totalPagesCount])) {
                $pagesByTotalCount[$totalPagesCount] = [];
            }
            $pagesByTotalCount[$totalPagesCount][] = $pageNo;
        }

        // === Create output PDFs for each page group ===
        $this->separatedFiles = [];
        foreach ($pagesByTotalCount as $totalCount => $pageNumbers) {
            $pdf = new Fpdi();
            $pdf->setSourceFile($this->sourceFile);

            // Add each page from this group to the PDF
            foreach ($pageNumbers as $pageNo) {
                $tplId = $pdf->importPage($pageNo);
                $size = $pdf->getTemplateSize($tplId);
                
                $pdf->addPage($size['width'] > $size['height'] ? 'L' : 'P', [$size['width'], $size['height']]);
                $pdf->useTemplate($tplId);
            }

            // Generate filename based on page count and save
            $sourceBasename = pathinfo($this->sourceFile, PATHINFO_FILENAME);
            $outputDir = dirname($this->sourceFile);
            $pageLabel = $totalCount === 1 ? 'single' : "pages_{$totalCount}";
            $filename = "{$outputDir}/{$sourceBasename}_split_{$pageLabel}.pdf";

            $pdf->output('F', $filename);
            $this->separatedFiles[$totalCount] = $filename;
        }

        return $this->separatedFiles;
    }
}