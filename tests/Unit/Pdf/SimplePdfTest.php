<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Pdf;

use OCA\GestionProjets\Pdf\SimplePdf;
use OCA\GestionProjets\Service\InterventionReportService;
use PHPUnit\Framework\TestCase;

class SimplePdfTest extends TestCase {
	private static function png(int $w, int $h): string {
		$im = imagecreatetruecolor($w, $h);
		imagefill($im, 0, 0, (int)imagecolorallocate($im, 20, 60, 160));
		ob_start();
		imagepng($im);
		return (string)ob_get_clean();
	}

	public function testDocumentStructure(): void {
		$pdf = new SimplePdf('Rapport d’intervention');
		$pdf->addPage();
		$pdf->text(40, 60, 'Été « ça » 12,50 € — (test)', 14, true);
		$jpeg = SimplePdf::toJpeg(self::png(40, 20));
		$this->assertNotNull($jpeg);
		$pdf->jpeg($jpeg['data'], 40, 80, 100, 50);
		$pdf->addPage();
		$pdf->text(40, 60, 'Page 2');
		$out = $pdf->output();
		$this->assertStringStartsWith('%PDF-1.4', $out);
		$this->assertStringEndsWith("%%EOF\n", $out);
		$this->assertSame(2, $pdf->pageCount());
		$this->assertStringContainsString('/Count 2', $out);
		$this->assertStringContainsString('/Subtype /Image /Width 40 /Height 20', $out);
		// Table des références : chaque décalage pointe bien sur « n 0 obj »
		preg_match('/startxref\n(\d+)/', $out, $m);
		$xref = substr($out, (int)$m[1]);
		preg_match_all('/^(\d{10}) 00000 n $/m', $xref, $offsets);
		foreach ($offsets[1] as $i => $offset) {
			$this->assertSame(($i + 1) . ' 0 obj', substr($out, (int)$offset, strlen(($i + 1) . ' 0 obj')));
		}
	}

	public function testEncodingAndWidths(): void {
		$this->assertSame("\xC9t\xE9 \x80", SimplePdf::encode('Été €'));
		$this->assertSame('ok', SimplePdf::encode("o\u{1F44D}k"));
		$this->assertEqualsWithDelta(SimplePdf::width('e', 10), SimplePdf::width('é', 10), 0.001);
		$this->assertGreaterThan(SimplePdf::width('iiii', 10), SimplePdf::width('MMMM', 10));
	}

	public function testWrap(): void {
		$lines = SimplePdf::wrap(str_repeat('mot ', 60) . "\nfin", 200, 10);
		$this->assertGreaterThan(2, count($lines));
		foreach ($lines as $line) {
			$this->assertLessThanOrEqual(200, SimplePdf::width($line, 10));
		}
		$this->assertSame('fin', end($lines));
		// Mot plus long que la ligne
		$this->assertGreaterThan(1, count(SimplePdf::wrap(str_repeat('x', 300), 100, 10)));
	}

	public function testSignatureAndParts(): void {
		$sig = InterventionReportService::signatureJpeg('data:image/png;base64,' . base64_encode(self::png(300, 120)));
		$this->assertNotNull($sig);
		$this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($sig)[2]);
		$this->assertNull(InterventionReportService::signatureJpeg('data:image/svg+xml;base64,PHN2Zz4='));
		$this->assertNull(InterventionReportService::signatureJpeg('pas une image'));
		$this->assertSame([['label' => 'Filtre G4', 'qty' => '2'], ['label' => 'Courroie', 'qty' => '']],
			InterventionReportService::parts([['label' => ' Filtre G4 ', 'qty' => 2], ['label' => ''], 'Courroie']));
	}
}
