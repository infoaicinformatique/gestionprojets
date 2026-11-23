<?php
/**
 * Widget de synthèse d'un projet (salons Element / Matrix). Page autonome en lecture seule.
 *
 * @var array $_
 */
$e = static fn ($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$d = static fn ($v) => $v ? date('d/m/Y', (int)strtotime((string)$v)) : '';
$status = [
	'planned' => 'Planifié', 'active' => 'Actif', 'on_hold' => 'En pause', 'completed' => 'Terminé', 'cancelled' => 'Annulé',
	'todo' => 'À faire', 'in_progress' => 'En cours', 'review' => 'En revue', 'blocked' => 'Bloquée', 'done' => 'Terminée',
];
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php if (empty($_['notFound'])): ?><meta http-equiv="refresh" content="300"><?php endif; ?>
<title><?php echo empty($_['notFound']) ? $e($_['project']->getName()) : 'Projet introuvable'; ?></title>
<style>
:root { --bg: #fff; --fg: #222; --muted: #6b6b6b; --border: #e3e3e3; --soft: #f4f5f7; --accent: <?php echo empty($_['notFound']) ? $e($_['project']->getColor()) : '#0082c9'; ?>; --red: #d6342c; --green: #2d8a46; }
@media (prefers-color-scheme: dark) { :root { --bg: #181a1f; --fg: #e8e8e8; --muted: #a0a3a8; --border: #2e3138; --soft: #22252b; } }
* { box-sizing: border-box; }
body { margin: 0; padding: 12px 14px; font: 14px/1.4 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--fg); }
a { color: inherit; }
header { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
.bar { width: 6px; align-self: stretch; border-radius: 3px; background: var(--accent); }
h1 { font-size: 17px; margin: 0; flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sub { color: var(--muted); font-size: 12px; }
.btn { display: inline-block; padding: 6px 12px; border-radius: 16px; background: var(--accent); color: #fff; text-decoration: none; font-weight: 600; font-size: 13px; white-space: nowrap; }
.btn.alt { background: var(--soft); color: var(--fg); border: 1px solid var(--border); }
.kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 8px; margin: 10px 0; }
.kpi { background: var(--soft); border-radius: 10px; padding: 8px 10px; }
.kpi b { display: block; font-size: 19px; }
.kpi span { color: var(--muted); font-size: 12px; }
.kpi.bad b { color: var(--red); }
.progress { height: 8px; background: var(--border); border-radius: 4px; overflow: hidden; position: relative; margin-top: 6px; }
.progress i { position: absolute; inset: 0 auto 0 0; background: var(--accent); }
.progress em { position: absolute; top: -2px; bottom: -2px; width: 2px; background: var(--fg); opacity: .6; }
.cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); margin: 10px 0 4px; }
ul { list-style: none; margin: 0; padding: 0; }
li { display: flex; justify-content: space-between; gap: 8px; padding: 5px 0; border-bottom: 1px solid var(--border); }
li span:first-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
li span:last-child { white-space: nowrap; color: var(--muted); font-variant-numeric: tabular-nums; }
.late span:last-child { color: var(--red); font-weight: 600; }
.ok { color: var(--green); }
.empty { color: var(--muted); font-size: 13px; padding: 4px 0; }
footer { margin-top: 12px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
footer .sub { margin-left: auto; }
</style>
</head>
<body>
<?php if (!empty($_['notFound'])): ?>
	<p class="empty">Ce widget de projet n'est plus disponible (lien révoqué ou projet supprimé).</p>
<?php else:
	$p = $_['project'];
	$s = $_['stats'];
	?>
	<header>
		<span class="bar"></span>
		<div style="min-width:0;flex:1">
			<h1><?php echo $p->getCode() ? $e($p->getCode()) . ' · ' : ''; ?><?php echo $e($p->getName()); ?></h1>
			<div class="sub">
				<?php echo $e($status[$p->getStatus()] ?? $p->getStatus()); ?>
				<?php if ($p->getStartDate() || $p->getEndDate()): ?> · <?php echo $e($d($p->getStartDate()) ?: '…'); ?> → <?php echo $e($d($p->getEndDate()) ?: '…'); ?><?php endif; ?>
				<?php if ($p->getArchived()): ?> · archivé<?php endif; ?>
			</div>
		</div>
		<a class="btn" href="<?php echo $e($_['projectUrl']); ?>" target="_blank" rel="noopener">Ouvrir le projet</a>
	</header>

	<div class="kpis">
		<div class="kpi">
			<b><?php echo (int)$s['progress']; ?> %</b>
			<span>Avancement<?php if ($_['plannedProgress'] !== null): ?> · prévu <?php echo (int)$_['plannedProgress']; ?> %<?php endif; ?></span>
			<div class="progress"><i style="width: <?php echo (int)$s['progress']; ?>%"></i><?php if ($_['plannedProgress'] !== null): ?><em style="left: <?php echo (int)$_['plannedProgress']; ?>%"></em><?php endif; ?></div>
		</div>
		<div class="kpi"><b><?php echo (int)$s['done']; ?> / <?php echo (int)$s['total']; ?></b><span>Tâches terminées</span></div>
		<div class="kpi<?php echo $s['overdue'] ? ' bad' : ''; ?>"><b><?php echo (int)$s['overdue']; ?></b><span>En retard</span></div>
		<div class="kpi<?php echo $s['blocked'] ? ' bad' : ''; ?>"><b><?php echo (int)$s['blocked']; ?></b><span>Bloquées</span></div>
	</div>

	<div class="cols">
		<section>
			<h2>Jalons</h2>
			<?php if (!$_['milestones']): ?><div class="empty">Aucun jalon</div><?php else: ?>
			<ul>
				<?php foreach ($_['milestones'] as $m):
					$late = $m['status'] !== 'done' && $m['endDate'] && $m['endDate'] < $_['today']; ?>
				<li class="<?php echo $late ? 'late' : ''; ?>"><span><?php echo $m['status'] === 'done' ? '<span class="ok">✔</span> ' : '◆ '; ?><?php echo $e($m['title']); ?></span><span><?php echo $e($d($m['endDate'])); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<?php endif; ?>
		</section>
		<section>
			<h2>Échéances à 14 jours</h2>
			<?php if (!$_['overdue'] && !$_['upcoming']): ?><div class="empty">Aucune échéance proche</div><?php else: ?>
			<ul>
				<?php foreach ($_['overdue'] as $t): ?>
				<li class="late"><span>⚠ <?php echo $e($t['title']); ?></span><span><?php echo $e($d($t['endDate'])); ?></span></li>
				<?php endforeach; ?>
				<?php foreach ($_['upcoming'] as $t): ?>
				<li><span><?php echo $e($t['title']); ?><?php echo $t['progress'] ? ' · ' . (int)$t['progress'] . ' %' : ''; ?></span><span><?php echo $e($d($t['endDate'])); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<?php endif; ?>
		</section>
		<section>
			<h2>Terminées cette semaine</h2>
			<?php if (!$_['recent']): ?><div class="empty">Rien pour le moment</div><?php else: ?>
			<ul>
				<?php foreach ($_['recent'] as $t): ?>
				<li><span><span class="ok">✔</span> <?php echo $e($t['title']); ?></span><span><?php echo $e(date('d/m', $t['completedAt'])); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<?php endif; ?>
		</section>
	</div>

	<footer>
		<a class="btn alt" href="<?php echo $e($_['ganttUrl']); ?>" target="_blank" rel="noopener">Planning (Gantt)</a>
		<span class="sub">Mis à jour le <?php echo $e(date('d/m/Y à H:i')); ?></span>
	</footer>
<?php endif; ?>
</body>
</html>
