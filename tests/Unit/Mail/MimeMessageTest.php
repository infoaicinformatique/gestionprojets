<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Mail;

use OCA\GestionProjets\Mail\MimeMessage;
use PHPUnit\Framework\TestCase;

class MimeMessageTest extends TestCase {
	public function testMultipartWithAttachment(): void {
		$pdf = base64_encode('%PDF-1.4 test');
		$raw = "From: =?UTF-8?B?SsOpcsO0bWUgTWFydGlu?= <Jerome.Martin@Exemple.fr>\r\n"
			. "To: projets+CHA@exemple.fr\r\n"
			. "Subject: =?UTF-8?Q?Fuite_d=27eau_=C3=A0_l=27=C3=A9tage?=\r\n"
			. "Message-ID: <abc@exemple.fr>\r\n"
			. "MIME-Version: 1.0\r\n"
			. "Content-Type: multipart/mixed; boundary=\"XX\"\r\n\r\n"
			. "--XX\r\nContent-Type: multipart/alternative; boundary=\"YY\"\r\n\r\n"
			. "--YY\r\nContent-Type: text/plain; charset=ISO-8859-1\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
			. "Bonjour,\r\nil y a une fuite =E0 l'=E9tage.\r\n"
			. "--YY\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n<p>Bonjour</p>\r\n--YY--\r\n"
			. "--XX\r\nContent-Type: application/pdf; name=\"plan.pdf\"\r\nContent-Disposition: attachment; filename*=UTF-8''plan%20%C3%A9tage.pdf\r\n"
			. "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split($pdf, 20, "\r\n") . "--XX--\r\n";
		$m = MimeMessage::parse($raw);
		$this->assertSame("Fuite d'eau à l'étage", $m->subject());
		$this->assertSame(['email' => 'jerome.martin@exemple.fr', 'name' => 'Jérôme Martin'], $m->from());
		$this->assertSame('abc@exemple.fr', $m->messageId());
		$this->assertSame(['projets+cha@exemple.fr'], $m->recipients());
		$this->assertStringContainsString("fuite à l'étage", $m->body());
		$this->assertCount(1, $m->attachments);
		$this->assertSame('plan étage.pdf', $m->attachments[0]['name']);
		$this->assertSame('%PDF-1.4 test', $m->attachments[0]['content']);
		$this->assertFalse($m->isAutomatic());
	}

	public function testHtmlOnlyAndReplyText(): void {
		$raw = "From: client@exemple.fr\nSubject: Re: [#12] Fuite\nContent-Type: text/html; charset=utf-8\n\n"
			. "<div>C'est réparé, merci&nbsp;!</div><div>Le 1 déc. 2026, Support a écrit :</div><blockquote>ancien</blockquote>";
		$m = MimeMessage::parse($raw);
		$this->assertSame("C'est réparé, merci\u{a0}!", $m->replyText());
		$this->assertSame('Re: [#12] Fuite', $m->subject());
	}

	public function testQuotedLinesRemoved(): void {
		$raw = "From: a@b.fr\nSubject: x\n\nNouvelle info\n> ancienne ligne\n> autre\n";
		$this->assertSame('Nouvelle info', MimeMessage::parse($raw)->replyText());
	}

	public function testAutomaticReplies(): void {
		$this->assertTrue(MimeMessage::parse("From: a@b.fr\nAuto-Submitted: auto-replied\nSubject: Absent\n\nx")->isAutomatic());
		$this->assertTrue(MimeMessage::parse("From: a@b.fr\nPrecedence: bulk\nSubject: News\n\nx")->isAutomatic());
	}

	public function testFoldedHeadersAndInlineImage(): void {
		$raw = "From: \"Dupont, Paul\" <paul@x.fr>\r\nSubject: Une demande\r\n assez longue\r\n"
			. "Content-Type: multipart/related; boundary=b1\r\n\r\n--b1\r\nContent-Type: text/plain\r\n\r\nVoir photo\r\n"
			. "--b1\r\nContent-Type: image/jpeg; name=photo.jpg\r\nContent-Disposition: inline; filename=photo.jpg\r\nContent-Transfer-Encoding: base64\r\n\r\n"
			. base64_encode('JPEGDATA') . "\r\n--b1--";
		$m = MimeMessage::parse($raw);
		$this->assertSame('Une demande assez longue', $m->subject());
		$this->assertSame('Dupont, Paul', $m->from()['name']);
		$this->assertSame('photo.jpg', $m->attachments[0]['name'] ?? null);
		$this->assertSame('JPEGDATA', $m->attachments[0]['content']);
	}
}
