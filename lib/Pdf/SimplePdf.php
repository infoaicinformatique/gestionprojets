<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Pdf;

/**
 * Générateur PDF minimal, sans dépendance : pages A4, polices standard Helvetica et Helvetica-Bold (encodage
 * WinAnsi, accents français compris), texte avec retour à la ligne, traits, rectangles et images JPEG.
 *
 * Les coordonnées des méthodes publiques partent du HAUT de la page (comme une mise en page classique) ;
 * la conversion vers le repère PDF (origine en bas à gauche) est faite ici.
 */
class SimplePdf {
	public const WIDTH = 595.28;
	public const HEIGHT = 841.89;

	/** Largeurs Helvetica (1/1000 em) des caractères 32 à 126 */
	private const REGULAR = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015,
		667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
		278, 278, 278, 469, 556, 333,
		556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500,
		334, 260, 334, 584];
	private const BOLD = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975,
		722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
		333, 278, 333, 584, 556, 333,
		556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500,
		389, 280, 389, 584];
	/** Lettre de base des caractères 192 à 255 (Latin-1), pour la largeur des lettres accentuées */
	private const LATIN_BASE = 'AAAAAAACEEEEIIIIDNOOOOOxOUUUUYTsaaaaaaaceeeeiiiidnooooo/ouuuuyty';

	/** @var list<string> contenu de chaque page */
	private array $pages = [];
	/** @var list<array{data: string, w: int, h: int, gray: bool}> */
	private array $images = [];
	private string $title;

	public function __construct(string $title = '') {
		$this->title = $title;
	}

	public function addPage(): void {
		$this->pages[] = '';
	}

	public function pageCount(): int {
		return count($this->pages);
	}

	private function out(string $op): void {
		if ($this->pages === []) {
			$this->addPage();
		}
		$last = array_key_last($this->pages);
		$this->pages[$last] .= $op . "\n";
	}

	private static function num(float $v): string {
		return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0';
	}

	/** Texte UTF-8 → Windows-1252 (les caractères hors de cette table sont retirés ou remplacés) */
	public static function encode(string $s): string {
		$s = strtr($s, ["\u{202F}" => ' ', "\u{00A0}" => ' ', "\u{2009}" => ' ', '✔' => 'x', '✓' => 'x', '→' => '->', '←' => '<-']);
		$s = (string)preg_replace('/[\x{2190}-\x{2BFF}\x{1F000}-\x{1FFFF}\x{FE0F}\x{200D}]/u', '', $s);
		$s = (string)preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $s);
		$out = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
		return is_string($out) ? $out : '';
	}

	private static function charWidth(int $c, bool $bold): int {
		$table = $bold ? self::BOLD : self::REGULAR;
		if ($c >= 32 && $c <= 126) {
			return $table[$c - 32];
		}
		if ($c >= 192) {
			$base = max(32, min(126, ord(self::LATIN_BASE[min(63, $c - 192)])));
			return $table[$base - 32] ?? 556;
		}
		return match ($c) {
			0x80 => 556, 0x85 => 1000, 0x91, 0x92 => $bold ? 278 : 222, 0x93, 0x94 => $bold ? 500 : 333,
			0x95 => 350, 0x96 => 556, 0x97 => 1000, 0xAB, 0xBB => 556, 0xB0 => 400, 0xA0 => 278,
			default => 556,
		};
	}

	/** Largeur (points) d'un texte UTF-8 */
	public static function width(string $text, float $size, bool $bold = false): float {
		$enc = self::encode($text);
		$w = 0;
		for ($i = 0, $n = strlen($enc); $i < $n; $i++) {
			$w += self::charWidth(ord($enc[$i]), $bold);
		}
		return $w * $size / 1000;
	}

	/**
	 * Découpe un texte (retours à la ligne compris) en lignes d'au plus $maxWidth points.
	 *
	 * @return list<string>
	 */
	public static function wrap(string $text, float $maxWidth, float $size, bool $bold = false): array {
		$lines = [];
		foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $paragraph) {
			$current = '';
			foreach (preg_split('/ +/', trim($paragraph)) ?: [] as $word) {
				if ($word === '') {
					continue;
				}
				$candidate = $current === '' ? $word : $current . ' ' . $word;
				if (self::width($candidate, $size, $bold) <= $maxWidth) {
					$current = $candidate;
					continue;
				}
				if ($current !== '') {
					$lines[] = $current;
				}
				// Mot plus long que la ligne : coupé
				while (self::width($word, $size, $bold) > $maxWidth && mb_strlen($word) > 1) {
					$cut = mb_strlen($word);
					while ($cut > 1 && self::width(mb_substr($word, 0, $cut), $size, $bold) > $maxWidth) {
						$cut--;
					}
					$lines[] = mb_substr($word, 0, $cut);
					$word = mb_substr($word, $cut);
				}
				$current = $word;
			}
			$lines[] = $current;
		}
		return $lines;
	}

	/**
	 * Texte sur une ligne ; $y est la ligne de base, mesurée depuis le haut de la page.
	 *
	 * @param array{0: float, 1: float, 2: float} $rgb couleur (0 à 1)
	 */
	public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, array $rgb = [0, 0, 0]): void {
		$enc = strtr(self::encode($text), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
		$this->out(sprintf('BT %s %s %s rg /%s %s Tf %s %s Td (%s) Tj ET',
			self::num($rgb[0]), self::num($rgb[1]), self::num($rgb[2]), $bold ? 'F2' : 'F1', self::num($size),
			self::num($x), self::num(self::HEIGHT - $y), $enc));
	}

	/** Texte aligné à droite sur $right */
	public function textRight(float $right, float $y, string $text, float $size = 10, bool $bold = false, array $rgb = [0, 0, 0]): void {
		$this->text($right - self::width($text, $size, $bold), $y, $text, $size, $bold, $rgb);
	}

	/** @param array{0: float, 1: float, 2: float} $rgb */
	public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $rgb = [0.75, 0.75, 0.75]): void {
		$this->out(sprintf('%s %s %s RG %s w %s %s m %s %s l S', self::num($rgb[0]), self::num($rgb[1]), self::num($rgb[2]),
			self::num($width), self::num($x1), self::num(self::HEIGHT - $y1), self::num($x2), self::num(self::HEIGHT - $y2)));
	}

	/**
	 * Rectangle ($y : bord haut, depuis le haut de la page) plein et/ou bordé.
	 *
	 * @param array{0: float, 1: float, 2: float}|null $fill
	 * @param array{0: float, 1: float, 2: float}|null $stroke
	 */
	public function rect(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $stroke = null, float $lineWidth = 0.5): void {
		$ops = '';
		if ($fill !== null) {
			$ops .= sprintf('%s %s %s rg ', self::num($fill[0]), self::num($fill[1]), self::num($fill[2]));
		}
		if ($stroke !== null) {
			$ops .= sprintf('%s %s %s RG %s w ', self::num($stroke[0]), self::num($stroke[1]), self::num($stroke[2]), self::num($lineWidth));
		}
		$ops .= sprintf('%s %s %s %s re %s', self::num($x), self::num(self::HEIGHT - $y - $h), self::num($w), self::num($h),
			$fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S'));
		$this->out($ops);
	}

	/**
	 * Image JPEG (données brutes) dans le cadre donné ($y : bord haut).
	 */
	public function jpeg(string $data, float $x, float $y, float $w, float $h): void {
		$info = @getimagesizefromstring($data);
		if ($info === false || ($info[2] ?? 0) !== IMAGETYPE_JPEG) {
			return;
		}
		$this->images[] = ['data' => $data, 'w' => (int)$info[0], 'h' => (int)$info[1], 'gray' => ($info['channels'] ?? 3) === 1];
		$name = 'Im' . count($this->images);
		$this->out(sprintf('q %s 0 0 %s %s %s cm /%s Do Q', self::num($w), self::num($h), self::num($x), self::num(self::HEIGHT - $y - $h), $name));
	}

	/**
	 * Convertit une image (JPEG, PNG, GIF, WebP…) en JPEG réduit, avec fond blanc. null si illisible.
	 *
	 * @return array{data: string, w: int, h: int}|null
	 */
	public static function toJpeg(string $bytes, int $maxSide = 1000, int $quality = 75): ?array {
		if (!function_exists('imagecreatefromstring')) {
			return null;
		}
		$src = @imagecreatefromstring($bytes);
		if ($src === false) {
			return null;
		}
		$w = imagesx($src);
		$h = imagesy($src);
		$scale = min(1, $maxSide / max($w, $h, 1));
		$nw = max(1, (int)round($w * $scale));
		$nh = max(1, (int)round($h * $scale));
		$dst = imagecreatetruecolor($nw, $nh);
		imagefill($dst, 0, 0, (int)imagecolorallocate($dst, 255, 255, 255));
		imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
		ob_start();
		imagejpeg($dst, null, $quality);
		$data = (string)ob_get_clean();
		return $data !== '' ? ['data' => $data, 'w' => $nw, 'h' => $nh] : null;
	}

	public function output(): string {
		if ($this->pages === []) {
			$this->addPage();
		}
		$objects = [];
		$add = static function (string $body) use (&$objects): int {
			$objects[] = $body;
			return count($objects);
		};
		$catalog = $add('');
		$pagesId = $add('');
		$f1 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
		$f2 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
		$xobjects = '';
		foreach ($this->images as $i => $img) {
			$id = $add(sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /%s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
				$img['w'], $img['h'], $img['gray'] ? 'DeviceGray' : 'DeviceRGB', strlen($img['data']), $img['data']));
			$xobjects .= sprintf('/Im%d %d 0 R ', $i + 1, $id);
		}
		$resources = sprintf('<< /Font << /F1 %d 0 R /F2 %d 0 R >> /XObject << %s>> >>', $f1, $f2, $xobjects);
		$kids = [];
		foreach ($this->pages as $content) {
			$stream = (string)gzcompress($content);
			$contentId = $add(sprintf("<< /Length %d /Filter /FlateDecode >>\nstream\n%s\nendstream", strlen($stream), $stream));
			$kids[] = $add(sprintf('<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R >>',
				$pagesId, self::num(self::WIDTH), self::num(self::HEIGHT), $resources, $contentId));
		}
		$objects[$catalog - 1] = sprintf('<< /Type /Catalog /Pages %d 0 R >>', $pagesId);
		$objects[$pagesId - 1] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', array_map(static fn ($k) => $k . ' 0 R', $kids)), count($kids));
		$info = $add(sprintf('<< /Title (%s) /Producer (Gestion de projets) /CreationDate (D:%s) >>',
			strtr(self::encode($this->title), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']), gmdate('YmdHis') . 'Z'));

		$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $i => $body) {
			$offsets[] = strlen($pdf);
			$pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref = strlen($pdf);
		$pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
		foreach ($offsets as $o) {
			$pdf .= sprintf("%010d 00000 n \n", $o);
		}
		$pdf .= sprintf("trailer\n<< /Size %d /Root %d 0 R /Info %d 0 R >>\nstartxref\n%d\n%%%%EOF\n", count($objects) + 1, $catalog, $info, $xref);
		return $pdf;
	}
}
