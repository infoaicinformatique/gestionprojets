<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Tests\Unit\Service;

use OCA\GestionProjets\Service\ReviewService;
use PHPUnit\Framework\TestCase;

class ReviewTest extends TestCase {
	public function testElementRepliesAreClassified(): void {
		$this->assertSame(['decision', 'on garde le prestataire'], ReviewService::classify('décision : on garde le prestataire'));
		$this->assertSame(['decision', 'budget validé'], ReviewService::classify('Decision - budget validé'));
		$this->assertSame(['decision', 'livraison en mars'], ReviewService::classify('✅ décidé : livraison en mars'));
		$this->assertSame(['action', 'Appeler EDF @alice 05/12'], ReviewService::classify('action : Appeler EDF @alice 05/12'));
		$this->assertSame(['action', 'relancer le devis'], ReviewService::classify('À faire: relancer le devis'));
		$this->assertSame(['action', 'mettre à jour le planning'], ReviewService::classify('tâche — mettre à jour le planning'));
		$this->assertSame(['remark', 'Je serai absent lundi'], ReviewService::classify('  Je serai absent lundi '));
		// « actionnaire » n'est pas une action, « décisionnel » pas une décision… sans séparateur, le mot suivant suffit
		$this->assertSame('remark', ReviewService::classify('Les actionnaires sont informés')[0]);
	}

	public function testReportMarkdownBecomesHtml(): void {
		$html = ReviewService::markdownToHtml("# Réunion — Projet\n\n> Animée par Alice\n\n## Actions\n\n"
			. "- [ ] Appeler EDF — Bob — [tâche #12](https://nc.example/t/12)\n- **Point** clé\n  - 📝 note <b>brute</b>\n- Fin\n\nTexte _important_");
		$this->assertStringContainsString('<h2>Réunion — Projet</h2>', $html);
		$this->assertStringContainsString('<blockquote>Animée par Alice</blockquote>', $html);
		$this->assertStringContainsString('<li>☐ Appeler EDF — Bob — <a href="https://nc.example/t/12">tâche #12</a>', $html);
		$this->assertStringContainsString('<strong>Point</strong> clé<ul><li>📝 note &lt;b&gt;brute&lt;/b&gt;</li></ul></li><li>Fin</li></ul>', $html);
		$this->assertStringContainsString('<p>Texte <em>important</em></p>', $html);
		$this->assertSame(substr_count($html, '<ul>'), substr_count($html, '</ul>'), 'listes bien fermées');
	}
}
