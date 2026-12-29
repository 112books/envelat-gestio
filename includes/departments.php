<?php
/**
 * Departaments amb un cap, i la pàgina on cada cap reparteix les seves tasques amb dia, hora i persona.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,string> clau => nom. */
function envelat_departments(): array {
	$text = trim( (string) envelat_setting( 'departments' ) ) ?: envelat_default_departments();
	$out  = array();
	foreach ( preg_split( '/\R/', $text ) as $line ) {
		$line = trim( $line );
		if ( '' !== $line ) {
			$out[ 'd' . substr( md5( $line ), 0, 8 ) ] = $line;
		}
	}
	return $out;
}

/** En l'idioma del web, no en el de qui mira: el nom en fa la clau i no pot canviar. */
function envelat_default_departments(): string {
	$switched = switch_to_locale( get_locale() );
	$text     = __( "Communication\nProduction\nAccounting\nProgramming\nFestivities", 'envelat-gestio' );
	if ( $switched ) {
		restore_previous_locale();
	}
	return $text;
}

function envelat_dept_head( string $dept ): int {
	return (int) ( ( (array) envelat_setting( 'dept_heads' ) )[ $dept ] ?? 0 );
}

function envelat_is_task_head( array $task, int $user ): bool {
	return $user && ! empty( $task['dept'] ) && envelat_dept_head( $task['dept'] ) === $user;
}

/** Canvia qui, quan i si està feta, sense tocar la resta de la tasca. */
function envelat_tasks_update( int $id, array $rows ): void {
	$tasks = envelat_dossier_get( $id, 'tasks' );
	foreach ( $rows as $i => $row ) {
		if ( ! isset( $tasks[ $i ] ) ) {
			continue;
		}
		$tasks[ $i ]['user'] = absint( $row['user'] ?? 0 );
		$tasks[ $i ]['due']  = envelat_clean_date( $row['due'] ?? '' );
		$tasks[ $i ]['time'] = envelat_clean_hour( $row['time'] ?? '' );
		$tasks[ $i ]['done'] = ! empty( $row['done'] );
	}
	update_post_meta( $id, 'envelat_d_tasks', wp_slash( $tasks ) );
}

/** @return int[] els acceptats i encara no tancats, per data. */
function envelat_tasks_dossiers(): array {
	$found = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		if ( envelat_dossier_get( $id, 'tasks' ) && in_array( envelat_dossier_get( $id, 'phase' ), array_diff( envelat_approved_phases(), array( 'tancat' ) ), true ) ) {
			$range        = envelat_dossier_range( $id );
			$found[ $id ] = $range ? $range[0] : '9999';
		}
	}
	asort( $found );
	return array_keys( $found );
}

function envelat_tasks_page(): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- només filtra la llista.
	$dept  = isset( $_GET['dept'] ) ? sanitize_key( $_GET['dept'] ) : '';
	$depts = envelat_departments();
	$users = envelat_dossier_users();
	echo '<div class="wrap"><h1>' . esc_html__( 'Tasks by department', 'envelat-gestio' ) . '</h1><p>';
	foreach ( array( '' => __( 'All', 'envelat-gestio' ) ) + $depts as $key => $name ) {
		$head  = $key ? get_userdata( envelat_dept_head( $key ) ) : null;
		$label = $head ? "$name ({$head->display_name})" : $name;
		echo '<a class="button' . ( $key === $dept ? ' button-primary' : '' ) . '" style="margin:0 .4em .4em 0" href="' . esc_url( admin_url( 'admin.php?page=envelat-tasks' . ( $key ? "&dept=$key" : '' ) ) ) . '"' . ( $key === $dept ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	echo '</p>';
	$any = false;
	foreach ( envelat_tasks_dossiers() as $id ) {
		$tasks = envelat_dossier_get( $id, 'tasks' );
		$shown = array_filter( $tasks, static fn( $task ) => ! $dept || ( $task['dept'] ?? '' ) === $dept );
		if ( ! $shown ) {
			continue;
		}
		$any    = true;
		$range  = envelat_dossier_range( $id );
		$done   = count( array_filter( array_column( $tasks, 'done' ) ) );
		$title  = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
		echo '<h2><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( $title ) . '</a>' . ( $range ? ' · ' . esc_html( envelat_date( get_option( 'date_format' ), $range[0] ) ) : '' ) . '</h2>';
		/* translators: 1: tasques fetes, 2: total. */
		echo '<p><progress max="' . count( $tasks ) . '" value="' . (int) $done . '" aria-hidden="true"></progress> ' . esc_html( sprintf( __( '%1$d of %2$d tasks done', 'envelat-gestio' ), $done, count( $tasks ) ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="envelat_tasks"><input type="hidden" name="dossier" value="' . (int) $id . '"><input type="hidden" name="dept" value="' . esc_attr( $dept ) . '">';
		wp_nonce_field( "envelat_tasks_$id" );
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr>';
		foreach ( array( __( 'Done', 'envelat-gestio' ), __( 'Task', 'envelat-gestio' ), __( 'Department', 'envelat-gestio' ), __( 'Who', 'envelat-gestio' ), __( 'Day', 'envelat-gestio' ), __( 'Time', 'envelat-gestio' ) ) as $column ) {
			echo '<th scope="col">' . esc_html( $column ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $shown as $i => $task ) {
			$name = static fn( string $what ) => esc_attr( "$what: {$task['text']}" );
			echo '<tr><td><input type="checkbox" name="t[' . (int) $i . '][done]" value="1"' . checked( $task['done'], true, false ) . ' aria-label="' . $name( __( 'Done', 'envelat-gestio' ) ) . '"></td>';
			echo '<td>' . esc_html( $task['text'] ) . '</td><td>' . esc_html( $depts[ $task['dept'] ?? '' ] ?? '' ) . '</td>';
			echo '<td><select name="t[' . (int) $i . '][user]" aria-label="' . $name( __( 'Who', 'envelat-gestio' ) ) . '"><option value="0"></option>';
			foreach ( $users as $user => $label ) {
				echo '<option value="' . (int) $user . '"' . selected( $task['user'], $user, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td><td><input type="date" name="t[' . (int) $i . '][due]" value="' . esc_attr( $task['due'] ) . '" aria-label="' . $name( __( 'Day', 'envelat-gestio' ) ) . '"></td>';
			echo '<td><input type="time" name="t[' . (int) $i . '][time]" value="' . esc_attr( $task['time'] ?? '' ) . '" aria-label="' . $name( __( 'Time', 'envelat-gestio' ) ) . '"></td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">' . esc_html__( 'Save', 'envelat-gestio' ) . '</button></p></form>';
	}
	if ( ! $any ) {
		echo '<p>' . esc_html__( 'No tasks pending. They are written in each accepted proposal.', 'envelat-gestio' ) . '</p>';
	}
	echo '</div>';
}

function envelat_tasks_post(): void {
	$id = absint( $_POST['dossier'] ?? 0 );
	check_admin_referer( "envelat_tasks_$id" );
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_dossier' !== get_post_type( $id ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat-gestio' ), 403 );
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- envelat_tasks_update neteja cada camp.
	envelat_tasks_update( $id, (array) wp_unslash( $_POST['t'] ?? array() ) );
	$dept = sanitize_key( $_POST['dept'] ?? '' );
	wp_safe_redirect( admin_url( 'admin.php?page=envelat-tasks' . ( $dept ? "&dept=$dept" : '' ) ) );
	exit;
}
add_action( 'admin_post_envelat_tasks', 'envelat_tasks_post' );

function envelat_tasks_menu(): void {
	add_submenu_page( ENVELAT_MENU, __( 'Tasks by department', 'envelat-gestio' ), __( 'Tasks', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-tasks', 'envelat_tasks_page' );
}
add_action( 'admin_menu', 'envelat_tasks_menu' );

/** Als ajustos: la llista i, a cadascun, qui n'és el cap. */
function envelat_departments_settings(): void {
	echo '<h2>' . esc_html__( 'Departments', 'envelat-gestio' ) . '</h2>';
	printf( '<p><label for="envelat-departments">%s</label><br><textarea id="envelat-departments" name="envelat[departments]" rows="6" class="large-text">%s</textarea></p>', esc_html__( 'One department or committee per line. Save to choose who heads each new one.', 'envelat-gestio' ), esc_textarea( (string) envelat_setting( 'departments' ) ?: envelat_default_departments() ) );
	$users = array( 0 => __( 'Nobody', 'envelat-gestio' ) ) + envelat_dossier_users();
	echo '<p>';
	foreach ( envelat_departments() as $key => $name ) {
		/* translators: %s: departament. */
		envelat_select( sprintf( __( 'Head of %s', 'envelat-gestio' ), $name ), "envelat[dept_heads][$key]", $users, envelat_dept_head( $key ) );
	}
	echo '</p>';
}
add_action( 'envelat_settings_sections', 'envelat_departments_settings' );
