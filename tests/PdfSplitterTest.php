<?php
use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Fpdi;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/PdfSplitter.php';

class PdfSplitterTest extends TestCase
{
    private $testPdfPath;
    private $tempDir;
    
    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/pdf_splitter_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
        
        // Create a simple test PDF with multiple pages
        $this->testPdfPath = $this->createTestPdf();
    }
    
    protected function tearDown(): void
    {
        // Clean up temporary files
        if (file_exists($this->testPdfPath)) {
            unlink($this->testPdfPath);
        }
        
        // Clean up any split files created during tests
        $files = glob($this->tempDir . '/*.pdf');
        foreach ($files as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        
        if (is_dir($this->tempDir)) {
            rmdir($this->tempDir);
        }
    }
    
    private function createTestPdf()
    {
        $pdf = new Fpdi();
        
        // Page 1 - Single page document
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(40, 10, 'Test Document Page 1');
        $pdf->Ln();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Page 1 of 1');
        
        // Page 2 - Multi-page document (page 1 of 2)
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(40, 10, 'Test Document Page 2');
        $pdf->Ln();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Page 1 of 2');
        
        // Page 3 - Multi-page document (page 2 of 2)
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(40, 10, 'Test Document Page 3');
        $pdf->Ln();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Page 2 of 2');
        
        // Page 4 - Another single page document
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(40, 10, 'Test Document Page 4');
        $pdf->Ln();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Page 1 of 1');
        
        $testFile = $this->tempDir . '/test_document.pdf';
        $pdf->Output('F', $testFile);
        
        return $testFile;
    }
    
    public function testConstructor()
    {
        $splitter = new PdfSplitter($this->testPdfPath);
        $this->assertInstanceOf(PdfSplitter::class, $splitter);
    }
    
    public function testConstructorWithNonExistentFile()
    {
        $this->expectException(\Exception::class);
        $splitter = new PdfSplitter('/non/existent/file.pdf');
    }
    
    public function testSplitByPages()
    {
        $splitter = new PdfSplitter($this->testPdfPath);
        $result = $splitter->splitByPages();
        
        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
        
        // Should have created files for different page counts
        $this->assertArrayHasKey(1, $result); // Single page documents
        $this->assertArrayHasKey(2, $result); // Two-page documents
        
        // Verify files were created
        foreach ($result as $filename) {
            $this->assertFileExists($filename);
            $this->assertStringEndsWith('.pdf', $filename);
        }
    }
    
    public function testSplitByPagesWithSinglePageDocuments()
    {
        // Create a PDF with only single page documents
        $pdf = new Fpdi();
        
        for ($i = 1; $i <= 3; $i++) {
            $pdf->AddPage();
            $pdf->SetFont('Arial', '', 12);
            $pdf->Cell(40, 10, "Single page document $i");
            $pdf->Ln();
            $pdf->Cell(40, 10, 'Page 1 of 1');
        }
        
        $singlePageFile = $this->tempDir . '/single_pages.pdf';
        $pdf->Output('F', $singlePageFile);
        
        $splitter = new PdfSplitter($singlePageFile);
        $result = $splitter->splitByPages();
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey(1, $result);
        $this->assertCount(1, $result); // Only single page documents
        
        unlink($singlePageFile);
    }
    
    public function testSplitByPagesWithMultiPageDocuments()
    {
        // Create a PDF with only multi-page documents
        $pdf = new Fpdi();
        
        // 3-page document
        for ($i = 1; $i <= 3; $i++) {
            $pdf->AddPage();
            $pdf->SetFont('Arial', '', 12);
            $pdf->Cell(40, 10, "Multi-page document - Page $i");
            $pdf->Ln();
            $pdf->Cell(40, 10, "Page $i of 3");
        }
        
        $multiPageFile = $this->tempDir . '/multi_pages.pdf';
        $pdf->Output('F', $multiPageFile);
        
        $splitter = new PdfSplitter($multiPageFile);
        $result = $splitter->splitByPages();
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey(3, $result);
        $this->assertCount(1, $result); // Only 3-page documents
        
        unlink($multiPageFile);
    }
    
    public function testSplitByPagesWithNoPageMarkers()
    {
        // Create a PDF without "Page X of Y" markers
        $pdf = new Fpdi();
        
        for ($i = 1; $i <= 3; $i++) {
            $pdf->AddPage();
            $pdf->SetFont('Arial', '', 12);
            $pdf->Cell(40, 10, "Document page $i");
            $pdf->Ln();
            $pdf->Cell(40, 10, 'Content without page markers');
        }
        
        $noMarkersFile = $this->tempDir . '/no_markers.pdf';
        $pdf->Output('F', $noMarkersFile);
        
        $splitter = new PdfSplitter($noMarkersFile);
        $result = $splitter->splitByPages();
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey(1, $result); // Should treat as single pages
        $this->assertCount(1, $result);
        
        unlink($noMarkersFile);
    }
    
    public function testSplitByPagesPreservesFileStructure()
    {
        $splitter = new PdfSplitter($this->testPdfPath);
        $result = $splitter->splitByPages();
        
        // Check that output files are in the same directory as source
        $sourceDir = dirname($this->testPdfPath);
        foreach ($result as $filename) {
            $this->assertStringStartsWith($sourceDir, $filename);
        }
    }
    
    public function testSplitByPagesGeneratesCorrectFilenames()
    {
        $splitter = new PdfSplitter($this->testPdfPath);
        $result = $splitter->splitByPages();
        
        $sourceBasename = pathinfo($this->testPdfPath, PATHINFO_FILENAME);
        
        foreach ($result as $pageCount => $filename) {
            $expectedPattern = "/{$sourceBasename}_split_(single|pages_{$pageCount})\\.pdf$/";
            $this->assertMatchesRegularExpression($expectedPattern, basename($filename));
        }
    }
}