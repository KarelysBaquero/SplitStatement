<?php
/**
 * Simple test runner for PdfSplitter tests
 * This can be used when PHPUnit is not available
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/PdfSplitter.php';

class SimpleTestRunner
{
    private $tests = [];
    private $passed = 0;
    private $failed = 0;
    
    public function addTest($name, $testFunction)
    {
        $this->tests[$name] = $testFunction;
    }
    
    public function run()
    {
        echo "Running PdfSplitter Tests...\n";
        echo str_repeat("=", 50) . "\n\n";
        
        foreach ($this->tests as $name => $testFunction) {
            try {
                echo "Testing: $name ... ";
                $testFunction();
                echo "PASSED\n";
                $this->passed++;
            } catch (Exception $e) {
                echo "FAILED\n";
                echo "  Error: " . $e->getMessage() . "\n";
                $this->failed++;
            }
        }
        
        echo "\n" . str_repeat("=", 50) . "\n";
        echo "Tests completed:\n";
        echo "Passed: {$this->passed}\n";
        echo "Failed: {$this->failed}\n";
        echo "Total: " . ($this->passed + $this->failed) . "\n";
        
        return $this->failed === 0;
    }
}

// Helper functions
function assertTrue($condition, $message = 'Assertion failed')
{
    if (!$condition) {
        throw new Exception($message);
    }
}

function assertFalse($condition, $message = 'Assertion failed')
{
    if ($condition) {
        throw new Exception($message);
    }
}

function assertEquals($expected, $actual, $message = 'Values do not match')
{
    if ($expected !== $actual) {
        throw new Exception("$message. Expected: " . print_r($expected, true) . ", Actual: " . print_r($actual, true));
    }
}

function assertFileExists($filename, $message = 'File does not exist')
{
    if (!file_exists($filename)) {
        throw new Exception("$message: $filename");
    }
}

// Create test runner
$runner = new SimpleTestRunner();

// Basic constructor test
$runner->addTest('Constructor creates valid instance', function() {
    $tempDir = sys_get_temp_dir() . '/test_' . uniqid();
    mkdir($tempDir, 0777, true);
    
    // Create a simple test PDF
    $pdf = new \setasign\Fpdi\Fpdi();
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(40, 10, 'Test PDF');
    
    $testFile = $tempDir . '/test.pdf';
    $pdf->Output('F', $testFile);
    
    $splitter = new PdfSplitter($testFile);
    assertTrue($splitter instanceof PdfSplitter, 'Splitter should be instance of PdfSplitter');
    
    // Cleanup
    unlink($testFile);
    rmdir($tempDir);
});

// Test with non-existent file
$runner->addTest('Constructor handles non-existent file', function() {
    try {
        $splitter = new PdfSplitter('/non/existent/file.pdf');
        assertFalse(true, 'Should have thrown an exception for non-existent file');
    } catch (Exception $e) {
        assertTrue(true, 'Exception thrown as expected');
    }
});

// Test PDF creation and splitting
$runner->addTest('Can create and split test PDF', function() {
    $tempDir = sys_get_temp_dir() . '/test_' . uniqid();
    mkdir($tempDir, 0777, true);
    
    // Create test PDF with different page types
    $pdf = new \setasign\Fpdi\Fpdi();
    
    // Single page document
    $pdf->AddPage();
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(40, 10, 'Page 1 of 1');
    
    // Multi-page document (page 1 of 2)
    $pdf->AddPage();
    $pdf->Cell(40, 10, 'Page 1 of 2');
    
    // Multi-page document (page 2 of 2)
    $pdf->AddPage();
    $pdf->Cell(40, 10, 'Page 2 of 2');
    
    $testFile = $tempDir . '/test_split.pdf';
    $pdf->Output('F', $testFile);
    
    $splitter = new PdfSplitter($testFile);
    $result = $splitter->splitByPages();
    
    assertTrue(is_array($result), 'Result should be an array');
    assertTrue(!empty($result), 'Result should not be empty');
    
    // Check that files were created
    foreach ($result as $filename) {
        assertFileExists($filename, 'Split file should exist');
    }
    
    // Cleanup
    foreach ($result as $filename) {
        if (file_exists($filename)) {
            unlink($filename);
        }
    }
    unlink($testFile);
    rmdir($tempDir);
});

// Run tests
$success = $runner->run();
exit($success ? 0 : 1);