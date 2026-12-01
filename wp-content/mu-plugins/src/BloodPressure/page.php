<?php
/** Tracker page served by Tracker::handle_request(). */

namespace HerefordNetAu\BloodPressure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wp_locale;

$page_url    = Tracker::url();
$month_value = $month->format( 'Y-m' );
$form_url    = add_query_arg( 'month', $month_value, $page_url );
$export_url  = add_query_arg( 'export', 'csv', $form_url );
$status      = 'GET' === $method && '1' === Tracker::input( $_GET, 'saved' ) ? 'Reading saved.' : '';
$deleted     = 'GET' === $method && '1' === Tracker::input( $_GET, 'deleted' );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Blood Pressure Tracker</title>
	<style>
		:root { color-scheme: light; font: 100%/1.55 system-ui, sans-serif; color: #1c2930; background: #f2f5f5; }
		* { box-sizing: border-box; }
		body { margin: 0; }
		main { max-width: 52rem; margin: 0 auto; padding: clamp(1rem, 4vw, 3rem) 1rem; }
		h1 { margin: 0 0 1rem; font-size: clamp(1.8rem, 5vw, 2.6rem); line-height: 1.15; }
		h2 { margin: 0 0 .75rem; font-size: 1.3rem; }
		p { margin: .5rem 0 1rem; }
		section { margin: 1.25rem 0; padding: clamp(1rem, 4vw, 1.75rem); background: #fff; border: 1px solid #d7e0e1; border-radius: .75rem; }
		a { color: #075a56; text-underline-offset: .2em; }
		nav { margin: 0 0 1.5rem; }
		form { display: flex; flex-wrap: wrap; gap: .75rem 1rem; align-items: end; }
		label, .filter-field { display: grid; gap: .25rem; }
		label { font-weight: 600; }
		input, select, button { font: inherit; max-width: 100%; }
		input, select { min-height: 2.65rem; padding: .4rem .5rem; border: 1px solid #7a898d; border-radius: .3rem; }
		input[type="number"] { width: 7rem; }
		button { min-height: 2.65rem; padding: .45rem .85rem; border: 1px solid #075a56; border-radius: .3rem; font-weight: 600; color: #fff; background: #075a56; cursor: pointer; }
		:focus-visible { outline: 3px solid #1a746e; outline-offset: 3px; }
		.actions { display: flex; gap: .75rem; align-items: center; }
		.review-actions { flex-basis: 100%; }
		.chart { margin: 1.25rem 0 .5rem; }
		.chart-title { margin-bottom: .25rem; font-weight: 600; }
		.chart-legend { display: flex; flex-wrap: wrap; gap: .25rem 1rem; margin: 0; padding: 0; list-style: none; font-size: .875rem; }
		.chart-legend li::before { display: inline-block; width: .65rem; height: .65rem; margin-inline: .2rem .5rem; content: ""; }
		.chart-systolic::before { background: #075a56; border-radius: 50%; }
		.chart-diastolic::before { background: #365899; transform: rotate(45deg); }
		.chart canvas { display: block; width: 100%; height: clamp(11.5rem, 42vw, 16rem); }
		.table-wrap { overflow-x: auto; }
		table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
		caption { text-align: left; font-weight: 600; margin: 1rem 0 .35rem; }
		th, td { padding: .6rem .5rem; text-align: start; border-bottom: 1px solid #d7e0e1; }
		.notice { padding: .75rem 1rem; border-radius: .3rem; background: #e1f3ee; }
		.error { background: #fbece8; color: #75291d; }
		.delete-button { min-height: 2.25rem; padding: .15rem .6rem; border-color: #a15b52; color: #75291d; background: #fff; }
		dialog { width: min(26rem, calc(100% - 2rem)); padding: 1.4rem; border: 1px solid #d7e0e1; border-radius: .75rem; color: inherit; }
		dialog::backdrop { background: rgb(28 41 48 / .62); }
		dialog progress { display: block; width: 100%; height: 1rem; margin-bottom: 1rem; accent-color: #075a56; }
		.secondary-button { color: #075a56; background: #fff; }
	</style>
</head>
<body>
<main>
	<nav aria-label="Site"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Back to site</a></nav>
	<h1>Blood Pressure Tracker</h1>
	<p id="tracker-notice" class="notice<?php echo '' !== $error ? ' error' : ''; ?>" role="<?php echo '' !== $error ? 'alert' : 'status'; ?>" tabindex="-1" <?php echo '' === $error && '' === $status ? 'hidden' : ''; ?>><?php echo esc_html( '' !== $error ? $error : $status ); ?></p>

	<?php if ( null !== $draft ) : ?>
		<section id="reading-entry" aria-labelledby="review-title">
			<h2 id="review-title" tabindex="-1">Review your reading</h2>
			<p>Compare the values with your monitor and correct or fill in any fields before saving.</p>
			<?php if ( $date_used ) : ?>
				<p>No clear date was found in the photo. The date below defaults to today.</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( $form_url ); ?>">
				<input type="hidden" name="bpm_action" value="save">
				<input type="hidden" name="draft_id" value="<?php echo esc_attr( $draft_id ); ?>">
				<?php wp_nonce_field( 'hereford_bpm_save_' . $draft_id, '_wpnonce', false ); ?>
				<label>Date
					<input type="date" name="date" min="1000-01-01" max="9999-12-31" value="<?php echo esc_attr( $draft['date'] ); ?>" required>
				</label>
				<label>Systolic (mmHg)
					<input type="number" name="systolic" min="1" max="999" inputmode="numeric" value="<?php echo esc_attr( $draft['systolic'] ); ?>" required>
				</label>
				<label>Diastolic (mmHg)
					<input type="number" name="diastolic" min="1" max="999" inputmode="numeric" value="<?php echo esc_attr( $draft['diastolic'] ); ?>" required>
				</label>
				<label>Pulse (bpm, optional)
					<input type="number" name="pulse" min="1" max="999" inputmode="numeric" value="<?php echo esc_attr( $draft['pulse'] ); ?>">
				</label>
				<div class="actions review-actions">
					<button type="submit">Save reading</button>
					<a href="<?php echo esc_url( $form_url ); ?>">Cancel</a>
				</div>
			</form>
		</section>
	<?php else : ?>
		<section id="reading-entry" aria-labelledby="upload-title">
			<h2 id="upload-title">Add a reading</h2>
			<?php if ( '' === Settings::api_key() ) : ?>
				<p>An administrator needs to configure photo analysis in Website Settings.</p>
			<?php else : ?>
				<p id="upload-help">
					Choose a clear JPEG, PNG, WebP or HEIC photo of the monitor.
					Large photos are resized before analysis. The photo is sent to OpenAI, and this site stores the confirmed reading only.
				</p>
				<noscript><p>The upload limit is <?php echo esc_html( size_format( $max_bytes, 1 ) ); ?> without browser resizing.</p></noscript>
				<form id="pressure-upload" method="post" enctype="multipart/form-data" action="<?php echo esc_url( $form_url ); ?>" data-max-edge="<?php echo esc_attr( PhotoReader::MAX_EDGE ); ?>">
					<input type="hidden" name="bpm_action" value="analyse">
					<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( $max_bytes ); ?>">
					<?php wp_nonce_field( 'hereford_bpm_analyse', '_wpnonce', false ); ?>
					<label>Monitor photo
						<input type="file" name="bpm_photo" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.heic,.heif" aria-describedby="upload-help" required>
					</label>
					<button type="submit">Analyse photo</button>
				</form>
				<dialog id="photo-progress" aria-labelledby="photo-progress-title">
					<h2 id="photo-progress-title">Photo analysis</h2>
					<p id="photo-progress-stage" role="status">Preparing photo…</p>
					<progress max="100" aria-labelledby="photo-progress-stage"></progress>
					<button class="secondary-button" type="button">Cancel</button>
				</dialog>
				<script src="<?php echo esc_url( plugins_url( 'upload.js', __FILE__ ) ); ?>" defer></script>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<section id="readings" aria-labelledby="readings-title">
		<h2 id="readings-title">Your readings</h2>
		<?php if ( $deleted ) : ?>
			<p class="notice" role="status">Reading deleted.</p>
		<?php endif; ?>
		<form method="get" action="<?php echo esc_url( $page_url . '#readings' ); ?>">
			<div class="filter-field">
				<label for="bpm-month">Month</label>
				<select id="bpm-month" name="month">
					<?php for ( $number = 1; $number <= 12; $number++ ) : ?>
						<?php $option = zeroise( $number, 2 ); ?>
						<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $month->format( 'm' ), $option ); ?>><?php echo esc_html( $wp_locale->get_month( $number ) ); ?></option>
					<?php endfor; ?>
				</select>
			</div>
			<div class="filter-field">
				<label for="bpm-year">Year</label>
				<select id="bpm-year" name="year">
					<?php foreach ( $years as $year ) : ?>
						<option value="<?php echo esc_attr( $year ); ?>" <?php selected( $month->format( 'Y' ), $year ); ?>><?php echo esc_html( $year ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="actions">
				<button type="submit">View readings</button>
				<?php if ( ! is_wp_error( $rows ) ) : ?>
					<a href="<?php echo esc_url( $export_url ); ?>">Export CSV</a>
				<?php endif; ?>
			</div>
		</form>
		<?php if ( is_wp_error( $rows ) ) : ?>
			<p class="notice error" role="alert"><?php echo esc_html( $rows->get_error_message() ); ?></p>
		<?php elseif ( empty( $rows ) ) : ?>
			<p>No readings for <?php echo esc_html( $month->format( 'F Y' ) ); ?>.</p>
		<?php else : ?>
			<figure class="chart" id="pressure-chart" hidden>
				<figcaption class="chart-title" id="pressure-chart-title">Blood pressure for <?php echo esc_html( $month->format( 'F Y' ) ); ?> (mmHg)</figcaption>
				<ul class="chart-legend">
					<li class="chart-systolic">Systolic</li>
					<li class="chart-diastolic">Diastolic</li>
				</ul>
				<canvas data-days="<?php echo esc_attr( $month->format( 't' ) ); ?>" role="img" aria-labelledby="pressure-chart-title" aria-describedby="pressure-chart-description"></canvas>
				<p id="pressure-chart-description" hidden>Each marker shows a reading on the day it was taken. Exact values are in the table below.</p>
			</figure>
			<div class="table-wrap">
				<table id="pressure-readings">
					<caption><?php echo esc_html( $month->format( 'F Y' ) ); ?></caption>
					<thead>
						<tr>
							<th scope="col">Date</th>
							<th scope="col">Systolic (mmHg)</th>
							<th scope="col">Diastolic (mmHg)</th>
							<th scope="col">Pulse (bpm)</th>
							<?php if ( $can_delete ) : ?>
								<th scope="col">Actions</th>
							<?php endif; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><time datetime="<?php echo esc_attr( $row['reading_date'] ); ?>"><?php echo esc_html( $row['reading_date'] ); ?></time></td>
								<td><?php echo esc_html( $row['systolic'] ); ?></td>
								<td><?php echo esc_html( $row['diastolic'] ); ?></td>
								<td><?php echo esc_html( $row['pulse'] ?? '—' ); ?></td>
								<?php if ( $can_delete ) : ?>
									<td>
										<form method="post" action="<?php echo esc_url( $form_url ); ?>" onsubmit="return window.confirm('Delete this reading permanently?');">
											<input type="hidden" name="bpm_action" value="delete">
											<input type="hidden" name="reading_id" value="<?php echo esc_attr( $row['id'] ); ?>">
											<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'hereford_bpm_delete_' . $row['id'] ) ); ?>">
											<button class="delete-button" type="submit" aria-label="<?php echo esc_attr( sprintf( 'Delete reading on %s, %s over %s', $row['reading_date'], $row['systolic'], $row['diastolic'] ) ); ?>">Delete</button>
										</form>
									</td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<script src="<?php echo esc_url( plugins_url( 'chart.js', __FILE__ ) ); ?>" defer></script>
		<?php endif; ?>
	</section>
</main>
</body>
</html>
