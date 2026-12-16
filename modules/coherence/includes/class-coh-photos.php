<?php
/**
 * TNG Suite – module « Cohérence des données » : vue des photos par défaut.
 * Liste en vignettes les médias dont la case « photo par défaut » est cochée (medialinks.defphoto = 1) et permet de la
 * décocher depuis la vue (action réservée aux administrateurs, avec jeton). C'est la seule action de ce module qui écrit
 * dans la base TNG (une colonne, d'une ligne de medialinks à la fois), et seulement sur demande explicite.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TNGCoh_Photos {
	const PER_PAGE = 60;

	public static function init() {
		add_action( 'wp_ajax_tngcoh_defphoto', array( __CLASS__, 'ajax_toggle' ) );
	}

	/** Dossier de base d'un média : chemin absolu conservé, sinon site TNG / type de média / fichier. */
	private static function media_url( $base, $type, $path ) {
		$path = trim( (string) $path );
		if ( '' === $path ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $path ) ) {
			return esc_url( $path );
		}
		if ( '' === $base ) {
			return '';
		}
		return esc_url( implode( '/', array_filter( array( $base, trim( (string) $type, '/' ), ltrim( $path, '/' ) ), 'strlen' ) ) );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		tngs_admin_header( 'Photos par défaut', array( 'module' => '' ) );
		echo '<h2>' . esc_html( tngs_t( 'Photos par défaut' ) ) . '</h2>';
		echo '<p>' . esc_html( tngs_t( 'Médias dont la case « photo par défaut » est cochée sur la fiche d’une personne (celle qui représente la personne dans les arbres et les listes). Le bouton « Retirer » décoche cette case dans TNG pour ce média ; le fichier et le rattachement à la personne ne sont pas touchés. Cette page est la seule du module qui modifie la base TNG ; elle est réservée aux administrateurs.' ) ) . '</p>';

		$trees = TNGCoh_Engine::trees();
		$db    = tngs_db();
		if ( ! $trees || ! $db ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( tngs_t( 'Aucun arbre trouvé : vérifiez la connexion à la base TNG (TNG Suite > Général).' ) ) . '</p></div></div>';
			return;
		}
		$g    = $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- simple lecture de filtres.
		$tree = isset( $g['tngtree'] ) ? sanitize_text_field( wp_unslash( $g['tngtree'] ) ) : '';
		if ( ! isset( $trees[ $tree ] ) ) {
			$def  = tngs_gedcom();
			$keys = array_keys( $trees );
			$tree = '' !== $def && isset( $trees[ $def ] ) ? $def : (string) $keys[0];
		}
		$q    = isset( $g['q'] ) ? sanitize_text_field( wp_unslash( $g['q'] ) ) : '';
		$multi = ! empty( $g['multi'] ) ? 1 : 0;
		$kind  = isset( $g['kind'] ) && in_array( $g['kind'], array( 'I', 'F' ), true ) ? (string) $g['kind'] : '';   // rattachement : individu ou famille
		$pg   = max( 1, isset( $g['pg'] ) ? (int) $g['pg'] : 1 );
		$p    = tngs_prefix();
		$ml   = "`{$p}medialinks`";

		$where = "l.gedcom = %s AND l.defphoto = '1'";
		$args  = array( $tree );
		if ( '' !== $kind ) {
			$where .= ' AND l.linktype = %s';
			$args[] = $kind;
		}
		if ( '' !== $q ) {
			$like   = '%' . $db->esc_like( $q ) . '%';
			$where .= ' AND (p.lastname LIKE %s OR p.firstname LIKE %s OR l.personID LIKE %s OR CONCAT(p.firstname, \' \', p.lastname) LIKE %s OR h.lastname LIKE %s OR w.lastname LIKE %s)';
			array_push( $args, $like, $like, $like, $like, $like, $like );
		}
		if ( $multi ) {
			$where .= " AND (SELECT COUNT(*) FROM {$ml} l2 WHERE l2.gedcom = l.gedcom AND l2.personID = l.personID AND l2.defphoto = '1') > 1";
		}
		$from = "FROM {$ml} l INNER JOIN `{$p}media` m ON m.mediaID = l.mediaID LEFT JOIN `{$p}people` p ON p.personID = l.personID AND p.gedcom = l.gedcom AND l.linktype = 'I'
			LEFT JOIN `{$p}families` f ON f.familyID = l.personID AND f.gedcom = l.gedcom AND l.linktype = 'F'
			LEFT JOIN `{$p}people` h ON h.personID = f.husband AND h.gedcom = f.gedcom
			LEFT JOIN `{$p}people` w ON w.personID = f.wife AND w.gedcom = f.gedcom";
		$prev = $db->suppress_errors( true );
		$tot  = (int) $db->get_var( $db->prepare( "SELECT COUNT(*) {$from} WHERE {$where}", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$off  = ( $pg - 1 ) * self::PER_PAGE;
		$rows = $db->get_results(
			$db->prepare(
				"SELECT l.medialinkID, l.personID, l.mediaID, m.path, m.thumbpath, m.mediatypeID, m.description, l.linktype, p.firstname, p.lastname, h.firstname AS hfn, h.lastname AS hln, w.firstname AS wfn, w.lastname AS wln,
				 (SELECT COUNT(*) FROM {$ml} l2 WHERE l2.gedcom = l.gedcom AND l2.personID = l.personID AND l2.defphoto = '1' AND l2.linktype = l.linktype) AS nd
				 {$from} WHERE {$where} ORDER BY p.lastname, p.firstname, l.personID, l.medialinkID LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( $args, array( self::PER_PAGE, $off ) )
			),
			ARRAY_A
		);
		$err = (string) $db->last_error;
		$db->suppress_errors( $prev );

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'tng-coherence-photos'; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '#tng-coherence-photos" class="tngcoh-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
		echo '<label>' . esc_html( tngs_t( 'Arbre' ) ) . ' <select name="tngtree">';
		foreach ( $trees as $id => $nm ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $tree, $id, false ) . '>' . esc_html( $nm . ( $nm !== $id ? ' (' . $id . ')' : '' ) ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label>' . esc_html( tngs_t( 'Rattachée à' ) ) . ' <select name="kind"><option value="">' . esc_html( tngs_t( 'Individus et familles' ) ) . '</option><option value="I"' . selected( $kind, 'I', false ) . '>' . esc_html( tngs_t( 'Individus' ) ) . '</option><option value="F"' . selected( $kind, 'F', false ) . '>' . esc_html( tngs_t( 'Familles' ) ) . '</option></select></label> ';
		echo '<label>' . esc_html( tngs_t( 'Nom ou identifiant' ) ) . ' <input type="search" name="q" value="' . esc_attr( $q ) . '"></label> ';
		echo '<label><input type="checkbox" name="multi" value="1"' . checked( $multi, 1, false ) . '> ' . esc_html( tngs_t( 'Seulement les fiches avec plusieurs photos par défaut' ) ) . '</label> ';
		echo '<button type="submit" class="button">' . esc_html( tngs_t( 'Filtrer' ) ) . '</button></form>';

		if ( '' !== $err ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( tngs_t( 'Erreur de requête TNG :' ) ) . ' ' . esc_html( $err ) . '</p></div></div>';
			return;
		}
		echo '<p class="description" id="tngcoh-ph-count">' . esc_html( sprintf( tngs_t( '%d photo(s) par défaut.' ), $tot ) ) . '</p>';
		if ( ! $rows ) {
			echo '</div>';
			return;
		}
		$base  = untrailingslashit( tngs_site_url() );
		$nonce = wp_create_nonce( 'tngcoh' );
		$lbl   = array(
			'off'  => tngs_t( 'Retirer' ),
			'on'   => tngs_t( 'Rétablir' ),
			'done' => tngs_t( 'Retirée' ),
			'err'  => tngs_t( 'Échec : la base TNG n’a pas accepté la modification (l’utilisateur MySQL est peut-être en lecture seule).' ),
		);
		echo '<style>.tngcoh-ph{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;margin:12px 0}.tngcoh-ph figure{margin:0;padding:8px;border:1px solid #c3c4c7;background:#fff;border-radius:4px;text-align:center}.tngcoh-ph .ph{height:120px;display:flex;align-items:center;justify-content:center;background:#f6f7f7;overflow:hidden}.tngcoh-ph img{max-width:100%;max-height:120px}.tngcoh-ph figcaption{font-size:12px;margin-top:6px;word-break:break-word}.tngcoh-ph .off{opacity:.45}.tngcoh-ph .kind{display:inline-block;border-radius:3px;padding:0 5px;font-size:11px;color:#fff;background:#2271b1}.tngcoh-ph .kind.fam{background:#8a4b9d}.tngcoh-ph .multi{display:inline-block;background:#fcf0c3;border:1px solid #dba617;border-radius:3px;padding:0 4px;font-size:11px}</style>';
		echo '<div class="tngcoh-ph" data-nonce="' . esc_attr( $nonce ) . '" data-off="' . esc_attr( $lbl['off'] ) . '" data-on="' . esc_attr( $lbl['on'] ) . '" data-done="' . esc_attr( $lbl['done'] ) . '" data-err="' . esc_attr( $lbl['err'] ) . '" data-tree="' . esc_attr( $tree ) . '">';
		foreach ( $rows as $r ) {
			$fam   = 'F' === strtoupper( (string) $r['linktype'] );
			if ( $fam ) {
				$hn   = trim( (string) $r['hfn'] . ' ' . (string) $r['hln'] );
				$wn   = trim( (string) $r['wfn'] . ' ' . (string) $r['wln'] );
				$name = trim( $hn . ( '' !== $hn && '' !== $wn ? ' + ' : '' ) . $wn );
			} else {
				$name = trim( (string) $r['firstname'] . ' ' . (string) $r['lastname'] );
			}
			$name  = '' !== $name ? $name : (string) $r['personID'];
			$thumb = self::media_url( $base, $r['mediatypeID'], '' !== trim( (string) $r['thumbpath'] ) ? $r['thumbpath'] : $r['path'] );
			$full  = self::media_url( $base, $r['mediatypeID'], $r['path'] );
			$link  = '' !== $base ? esc_url( $base . ( $fam ? '/familygroup.php?familyID=' : '/getperson.php?personID=' ) . rawurlencode( (string) $r['personID'] ) . '&tree=' . rawurlencode( $tree ) ) : '';
			echo '<figure data-link="' . (int) $r['medialinkID'] . '"><div class="ph">';
			if ( '' !== $thumb ) {
				echo ( '' !== $full ? '<a href="' . esc_url( $full ) . '" target="_blank" rel="noopener">' : '' ) . '<img src="' . esc_url( $thumb ) . '" alt="" loading="lazy">' . ( '' !== $full ? '</a>' : '' );
			} else {
				echo '<span>' . esc_html( tngs_t( 'Aperçu indisponible' ) ) . '</span>';
			}
			echo '</div><figcaption>' . ( '' !== $link ? '<a href="' . $link . '" target="_blank" rel="noopener">' . esc_html( $name ) . '</a>' : esc_html( $name ) );
			echo '<br><span class="kind ' . ( $fam ? 'fam' : 'ind' ) . '">' . esc_html( $fam ? tngs_t( 'Famille' ) : tngs_t( 'Individu' ) ) . '</span> <code>' . esc_html( (string) $r['personID'] ) . '</code> · ' . esc_html( tngs_t( 'média' ) ) . ' ' . (int) $r['mediaID'];
			if ( (int) $r['nd'] > 1 ) {
				echo '<br><span class="multi">' . esc_html( sprintf( tngs_t( '%d photos par défaut' ), (int) $r['nd'] ) ) . '</span>';
			}
			echo '<br><button type="button" class="button button-small tngcoh-ph-btn" data-state="1">' . esc_html( $lbl['off'] ) . '</button></figcaption></figure>';
		}
		echo '</div>';

		$pages = (int) ceil( $tot / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<p class="tablenav-pages">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				$u = add_query_arg( array( 'page' => $page, 'tngtree' => $tree, 'q' => $q, 'multi' => $multi, 'kind' => $kind, 'pg' => $i ), admin_url( 'admin.php' ) );
				echo $i === $pg ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( $u ) . '#tng-coherence-photos">' . (int) $i . '</a> '; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</p>';
		}
		?>
		<script>
		(function () {
			var box = document.querySelector('.tngcoh-ph');
			if (!box) { return; }
			box.addEventListener('click', function (e) {
				var b = e.target.closest('.tngcoh-ph-btn');
				if (!b) { return; }
				var fig = b.closest('figure');
				var on = b.getAttribute('data-state') === '1' ? 0 : 1;   // état voulu : 0 = décocher (retirer), 1 = recocher (rétablir)
				b.disabled = true;
				var d = new FormData();
				d.append('action', 'tngcoh_defphoto');
				d.append('nonce', box.getAttribute('data-nonce'));
				d.append('tree', box.getAttribute('data-tree'));
				d.append('link', fig.getAttribute('data-link'));
				d.append('on', on);
				fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: d })
					.then(function (r) { return r.json(); })
					.then(function (j) {
						b.disabled = false;
						if (!j || !j.success) { alert(box.getAttribute('data-err')); return; }
						fig.classList.toggle('off', on === 0);
						b.textContent = box.getAttribute(on === 0 ? 'data-on' : 'data-off');   // « Rétablir » une fois retirée
						b.setAttribute('data-state', String(on));
					})
					.catch(function () { b.disabled = false; alert(box.getAttribute('data-err')); });
			});
		})();
		</script>
		</div>
		<?php
	}

	/** Coche ou décoche la photo par défaut d'un lien média (une seule ligne, vérifiée). */
	public static function ajax_toggle() {
		check_ajax_referer( 'tngcoh', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$id   = isset( $_POST['link'] ) ? (int) $_POST['link'] : 0;
		$on   = ! empty( $_POST['on'] ) ? '1' : '';
		$tree = isset( $_POST['tree'] ) ? sanitize_text_field( wp_unslash( $_POST['tree'] ) ) : '';
		$db   = tngs_db();
		if ( $id <= 0 || ! preg_match( '/^[A-Za-z0-9_\-]{1,40}$/', $tree ) || ! $db ) {
			wp_send_json_error( 'bad' );
		}
		$ml   = '`' . tngs_prefix() . 'medialinks`';
		$prev = $db->suppress_errors( true );
		$n    = $db->query( $db->prepare( "UPDATE {$ml} SET defphoto = %s WHERE medialinkID = %d AND gedcom = %s", $on, $id, $tree ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$err  = (string) $db->last_error;
		$db->suppress_errors( $prev );
		if ( false === $n || '' !== $err ) {
			wp_send_json_error( 'db' );
		}
		wp_send_json_success( array( 'on' => '1' === $on ? 1 : 0 ) );
	}
}
