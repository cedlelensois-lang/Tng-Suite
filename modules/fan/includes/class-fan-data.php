<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lecture des données TNG pour l'éventail : ascendance (numérotation de Sosa par générations),
 * descendance (par générations, avec l'index du parent) et fiches abrégées des personnes.
 */
class TNGFan_Data {

	/** Ascendance : 12 générations complètes = 8 191 ancêtres. Descendance : plafond séparé. */
	const ANC_CAP  = 8400;
	const DESC_CAP = 3000;

	private $db;
	private $p;
	private $tree;
	private $hide;
	private $noParentOrder = false;
	private $hasPrefix = null;
	private $hasNick   = null;
	private $cols      = array();
	public $truncated = false;
	public $truncatedAnc  = false;
	public $truncatedDesc = false;

	public function __construct( $db, $prefix, $tree, $hide ) {
		$this->db   = $db;
		$this->p    = $prefix;
		$this->tree = $tree;
		$this->hide = (bool) $hide;
	}

	private function t( $name ) {
		return '`' . $this->p . $name . '`';
	}

	/** @return array[] lignes associatives */
	private function rows( $sql, array $args ) {
		$q    = $args ? $this->db->prepare( $sql, $args ) : $sql;
		$rows = $this->db->get_results( $q, ARRAY_A );
		if ( null === $rows || '' !== $this->db->last_error ) {
			error_log( '[TNG Suite / Fan] ' . $this->db->last_error );
			throw new Exception( tngs_t( 'Erreur de lecture de la base TNG.' ) );
		}
		return $rows;
	}

	/** Liste de marqueurs %s pour une clause IN (les identifiants sont passés à prepare()). */
	private function in( array $ids ) {
		return implode( ',', array_fill( 0, max( 1, count( $ids ) ), '%s' ) );
	}

	/** Identifiants (chaînes) pour accompagner in(). */
	private function idv( array $ids ) {
		$ids = array_map( 'strval', array_values( $ids ) );
		return $ids ? $ids : array( '' );
	}

	/** Arbre utilisé : celui demandé, sinon celui qui contient la personne, sinon le premier. */
	public static function resolve_tree( $db, $prefix, $tree, $person ) {
		if ( '' !== $tree ) {
			return $tree;
		}
		$t = $db->get_var( $db->prepare( "SELECT gedcom FROM `{$prefix}people` WHERE personID = %s LIMIT 1", $person ) );
		if ( $t ) {
			return (string) $t;
		}
		$t = $db->get_var( "SELECT gedcom FROM `{$prefix}trees` ORDER BY treename LIMIT 1" );
		return $t ? (string) $t : '';
	}

	/** Père et mère de chaque enfant : [ enfant => [ père|null, mère|null ] ]. */
	private function parents( array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		$out  = array();
		$base = "SELECT c.personID AS child, f.husband, f.wife FROM {$this->t('children')} c INNER JOIN {$this->t('families')} f ON f.familyID = c.familyID AND f.gedcom = c.gedcom WHERE c.gedcom = %s AND c.personID IN (" . $this->in( $ids ) . ')';
		try {
			if ( $this->noParentOrder ) {
				throw new Exception( 'sans parentorder' );
			}
			$rows = $this->rows( $base . ' ORDER BY c.personID, c.parentorder', array_merge( array( $this->tree ), $this->idv( $ids ) ) );
		} catch ( Exception $e ) {
			$this->noParentOrder = true;
			$rows                = $this->rows( $base . ' ORDER BY c.personID', array_merge( array( $this->tree ), $this->idv( $ids ) ) );
		}
		foreach ( $rows as $r ) {
			if ( ! isset( $out[ $r['child'] ] ) ) {      // la première famille (naturelle) l'emporte
				$out[ $r['child'] ] = array(
					'' !== (string) $r['husband'] ? (string) $r['husband'] : null,
					'' !== (string) $r['wife'] ? (string) $r['wife'] : null,
				);
			}
		}
		return $out;
	}

	/** Enfants de chaque parent, dans l'ordre des unions puis des naissances : [ parent => [ [enfant, famille] ] ]. */
	private function children( array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		$in   = $this->in( $ids );
		$idv  = $this->idv( $ids );
		$rows = $this->rows(
			"SELECT f.familyID, f.husband, f.wife, c.personID AS child FROM {$this->t('families')} f INNER JOIN {$this->t('children')} c ON c.familyID = f.familyID AND c.gedcom = f.gedcom WHERE f.gedcom = %s AND (f.husband IN ($in) OR f.wife IN ($in)) ORDER BY f.marrdatetr, f.familyID, c.ordernum",
			array_merge( array( $this->tree ), $idv, $idv )
		);
		$out  = array();
		$seen = array();
		foreach ( $rows as $r ) {
			foreach ( array( $r['husband'], $r['wife'] ) as $par ) {
				$par = (string) $par;
				if ( '' !== $par && in_array( $par, $ids, true ) && ! isset( $seen[ $par . '|' . $r['child'] ] ) ) {
					$seen[ $par . '|' . $r['child'] ] = true;
					$out[ $par ][]                    = array( (string) $r['child'], (string) $r['familyID'] );
				}
			}
		}
		return $out;
	}

	/**
	 * Unions de chaque personne, dans le même ordre que children() :
	 * [ personne => [ [ famille, conjoint ou '', nombre d'enfants ] ] ].
	 */
	private function unions( array $ids ) {
		$out = array();
		foreach ( array_chunk( array_values( array_unique( $ids ) ), 400 ) as $chunk ) {
			$in   = $this->in( $chunk );
			$rows = $this->rows(
				"SELECT f.familyID, f.husband, f.wife, f.marrdate, f.marrdatetr, (SELECT COUNT(*) FROM {$this->t('children')} c WHERE c.familyID = f.familyID AND c.gedcom = f.gedcom) AS nch FROM {$this->t('families')} f WHERE f.gedcom = %s AND (f.husband IN ($in) OR f.wife IN ($in)) ORDER BY f.marrdatetr, f.familyID",
				array_merge( array( $this->tree ), $this->idv( $chunk ), $this->idv( $chunk ) )
			);
			$rows = tngs_marr_rows( $this->db, tngs_prefix(), $this->tree, $rows );
			foreach ( $rows as $r ) {
				list( $my, $mf ) = self::dates( isset( $r['marrdatetr'] ) ? $r['marrdatetr'] : '', isset( $r['marrdate'] ) ? $r['marrdate'] : '' );
				$h = (string) $r['husband'];
				$w = (string) $r['wife'];
				foreach ( array( array( $h, $w ), array( $w, $h ) ) as $pair ) {
					if ( '' !== $pair[0] && in_array( $pair[0], $chunk, true ) ) {
						$out[ $pair[0] ][] = array( (string) $r['familyID'], $pair[1], (int) $r['nch'], $my, $mf );
					}
				}
			}
		}
		return $out;
	}

	private function has_prefix() {
		if ( null === $this->hasPrefix ) {
			$r               = $this->db->get_results( "SHOW COLUMNS FROM {$this->t('people')} LIKE 'lnprefix'" );
			$this->hasPrefix = ! empty( $r );
		}
		return $this->hasPrefix;
	}

	/** La table TNG contient-elle cette colonne ? (résultat mémorisé) */
	private function has_col( $table, $col ) {
		$k = $table . '.' . $col;
		if ( ! isset( $this->cols[ $k ] ) ) {
			$r                = $this->db->get_results( "SHOW COLUMNS FROM {$this->t($table)} LIKE '" . esc_sql( $col ) . "'" );
			$this->cols[ $k ] = ! empty( $r );
		}
		return $this->cols[ $k ];
	}

	private function has_nick() {
		if ( null === $this->hasNick ) {
			$r             = $this->db->get_results( "SHOW COLUMNS FROM {$this->t('people')} LIKE 'nickname'" );
			$this->hasNick = ! empty( $r );
		}
		return $this->hasNick;
	}

	/** Surnom TNG sans guillemets ni parenthèses ; vide s'il n'est qu'un des prénoms. */
	private static function nick( $nick, $first ) {
		$n = trim( (string) $nick, " \t\n\r\"'“”«»()" );
		if ( '' === $n ) {
			return '';
		}
		$norm = function ( $x ) {
			return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $x ) ) ) );
		};
		$nn = $norm( $n );
		$ff = $norm( $first );
		if ( '' === $nn || $nn === $ff || in_array( $nn, preg_split( '/\s+/', $ff ), true ) ) {
			return '';
		}
		return $n;
	}

	/** Date abrégée : année, date numérique complète et texte d'origine. */
	private static function dates( $tr, $raw ) {
		$tr  = (string) $tr;
		$raw = trim( (string) $raw );
		$y   = '';
		$f   = '';
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $tr, $m ) && '0000' !== $m[1] ) {
			$y = $m[1];
			$f = ( '00' !== $m[3] && '00' !== $m[2] ) ? $m[3] . '.' . $m[2] . '.' . $m[1] : ( '00' !== $m[2] ? $m[2] . '.' . $m[1] : $m[1] );
		} elseif ( preg_match( '/\b(\d{4})\b/', $raw, $m ) ) {
			$y = $m[1];
			$f = $raw;
		}
		return array( $y, $f );
	}

	/** Fiches abrégées : [ id => [ ln, fn, s, by, bf, bp, dy, df, dp, h ] ]. Vivants/privés masqués si demandé. */
	public function persons( array $ids ) {
		$out = array();
		$ids = array_values( array_unique( $ids ) );
		foreach ( array_chunk( $ids, 400 ) as $chunk ) {
			$pre  = ( $this->has_prefix() ? ', lnprefix' : '' ) . ( $this->has_nick() ? ', nickname' : '' );
			$rows = $this->rows(
				"SELECT personID, firstname, lastname{$pre}, sex, birthdate, birthdatetr, birthplace, deathdate, deathdatetr, deathplace, living, private FROM {$this->t('people')} WHERE gedcom = %s AND personID IN (" . $this->in( $chunk ) . ')',
				array_merge( array( $this->tree ), $this->idv( $chunk ) )
			);
			foreach ( $rows as $r ) {
				$hidden = $this->hide && ( 1 === (int) $r['living'] || 1 === (int) $r['private'] );
				if ( $hidden ) {
					$out[ $r['personID'] ] = array( 'h' => 1 );
					continue;
				}
				list( $by, $bf ) = self::dates( $r['birthdatetr'], $r['birthdate'] );
				list( $dy, $df ) = self::dates( $r['deathdatetr'], $r['deathdate'] );
				$ln              = trim( ( isset( $r['lnprefix'] ) ? $r['lnprefix'] . ' ' : '' ) . $r['lastname'] );
				$sex             = strtoupper( (string) $r['sex'] );
				$out[ $r['personID'] ] = array(
					'ln' => $ln,
					'fn' => trim( (string) $r['firstname'] ),
					'nn' => self::nick( isset( $r['nickname'] ) ? $r['nickname'] : '', $r['firstname'] ),
					's'  => ( 'M' === $sex || 'F' === $sex ) ? $sex : '',
					'by' => $by,
					'bf' => $bf,
					'bp' => trim( (string) $r['birthplace'] ),
					'dy' => $dy,
					'df' => $df,
					'dp' => trim( (string) $r['deathplace'] ),
					'h'  => 0,
				);
			}
		}
		return $out;
	}

	/**
	 * @param bool $spouses Joindre les unions (conjoints) des personnes de la descendance et du centre.
	 * @return array|null [ anc => génération => [ids|null], desc => génération => [ [id, p, f] ], unions, persons, truncated ]
	 */
	public function build( $root, $asc, $desc, $spouses = false ) {
		$count = 1;
		$anc   = array( array( $root ) );
		for ( $g = 1; $g <= $asc; $g++ ) {
			$prev = array();
			foreach ( end( $anc ) as $id ) {
				if ( null !== $id ) {
					$prev[] = $id;
				}
			}
			$par = $this->parents( array_values( array_unique( $prev ) ) );
			$row = array();
			$any = false;
			foreach ( end( $anc ) as $id ) {
				$f     = ( null !== $id && isset( $par[ $id ] ) ) ? $par[ $id ][0] : null;
				$m     = ( null !== $id && isset( $par[ $id ] ) ) ? $par[ $id ][1] : null;
				$row[] = $f;
				$row[] = $m;
				$any   = $any || null !== $f || null !== $m;
			}
			if ( ! $any ) {
				break;
			}
			$count += count( array_filter( $row ) );
			if ( $count > self::ANC_CAP ) {
				$this->truncated    = true;
				$this->truncatedAnc = true;
				break;
			}
			$anc[] = $row;
		}

		$count = 1;
		$gens  = array( array( array( 'id' => $root, 'p' => -1, 'f' => '' ) ) );
		for ( $d = 1; $d <= $desc; $d++ ) {
			$last = end( $gens );
			$ids  = array();
			foreach ( $last as $n ) {
				$ids[] = $n['id'];
			}
			$ch  = $this->children( array_values( array_unique( $ids ) ) );
			$row = array();
			foreach ( $last as $idx => $n ) {
				foreach ( isset( $ch[ $n['id'] ] ) ? $ch[ $n['id'] ] : array() as $c ) {
					$row[] = array( 'id' => $c[0], 'p' => $idx, 'f' => $c[1] );
				}
			}
			if ( ! $row ) {
				break;
			}
			$count += count( $row );
			if ( $count > self::DESC_CAP ) {
				$this->truncated     = true;
				$this->truncatedDesc = true;
				break;
			}
			$gens[] = $row;
		}

		$all = array();
		foreach ( $anc as $row ) {
			foreach ( $row as $id ) {
				if ( null !== $id ) {
					$all[] = $id;
				}
			}
		}
		$descIds = array();
		foreach ( $gens as $row ) {
			foreach ( $row as $n ) {
				$all[]     = $n['id'];
				$descIds[] = $n['id'];
			}
		}
		$unions = array();
		if ( $spouses ) {
			$unions = $this->unions( $descIds );
			foreach ( $unions as $list ) {
				foreach ( $list as $u ) {
					if ( '' !== $u[1] ) {
						$all[] = $u[1];
					}
				}
			}
		}
		$persons = $this->persons( $all );
		if ( ! isset( $persons[ $root ] ) ) {
			return null;
		}
		$ancIds = array();
		foreach ( $anc as $row ) {
			foreach ( $row as $id ) {
				if ( null !== $id ) {
					$ancIds[] = $id;
				}
			}
		}
		return array(
			'weak'      => (object) $this->weak_links( $ancIds ),
			'anc'       => $anc,
			'desc'      => $gens,
			'unions'    => (object) $unions,
			'persons'   => $persons,
			'truncated' => $this->truncated,
			'truncAnc'  => $this->truncatedAnc,
			'truncDesc' => $this->truncatedDesc,
		);
	}

	/* ------------------------------------------------------------------ Liens incertains, arbre interactif, migrations */

	/** Types de lien parent-enfant considérés comme « naturels » (tout autre texte non vide = lien incertain ou non naturel). */
	private static function natural_rel( $v ) {
		$v = strtolower( trim( remove_accents( (string) $v ) ) );
		return '' === $v || in_array( $v, array( 'birth', 'natural', 'naturel', 'naturelle', 'naissance', 'biological', 'biologique', 'biologic' ), true );
	}

	/**
	 * Liens parent-enfant marqués dans TNG (colonnes frel / mrel : adopté, probable, etc.) :
	 * [ enfant => [ père incertain (0/1), mère incertaine (0/1) ] ]. Seuls les enfants ayant un lien marqué sont listés.
	 */
	private function weak_links( array $ids ) {
		$out = array();
		if ( ! $ids || ! $this->has_col( 'children', 'frel' ) || ! $this->has_col( 'children', 'mrel' ) ) {
			return $out;
		}
		foreach ( array_chunk( array_values( array_unique( $ids ) ), 400 ) as $chunk ) {
			$par  = $this->parents( $chunk );
			$rows = $this->rows(
				"SELECT c.personID AS child, c.frel, c.mrel, f.husband, f.wife FROM {$this->t('children')} c INNER JOIN {$this->t('families')} f ON f.familyID = c.familyID AND f.gedcom = c.gedcom WHERE c.gedcom = %s AND c.personID IN (" . $this->in( $chunk ) . ") AND (c.frel <> '' OR c.mrel <> '')",
				array_merge( array( $this->tree ), $this->idv( $chunk ) )
			);
			foreach ( $rows as $r ) {
				$ch = (string) $r['child'];
				if ( ! isset( $par[ $ch ] ) ) {
					continue;
				}
				// le marquage ne vaut que pour la famille retenue pour l'ascendance (la première, naturelle)
				if ( (string) $par[ $ch ][0] !== (string) $r['husband'] && '' !== (string) $r['husband'] ) {
					continue;
				}
				if ( (string) $par[ $ch ][1] !== (string) $r['wife'] && '' !== (string) $r['wife'] ) {
					continue;
				}
				$f = self::natural_rel( $r['frel'] ) ? 0 : 1;
				$m = self::natural_rel( $r['mrel'] ) ? 0 : 1;
				if ( $f || $m ) {
					$out[ $ch ] = array( $f, $m );
				}
			}
		}
		return $out;
	}

	/** Nombre d'ancêtres distincts de chaque personne (plafonné) : [ id => n ]. */
	public function anc_counts( array $ids, $cap = 5000, $maxGen = 30 ) {
		return $this->walk_counts( $ids, $cap, $maxGen, false );
	}

	/** Nombre de descendants distincts de chaque personne (plafonné) : [ id => n ]. */
	public function desc_counts( array $ids, $cap = 5000, $maxGen = 30 ) {
		return $this->walk_counts( $ids, $cap, $maxGen, true );
	}

	/** Parcours par génération de plusieurs personnes à la fois (une requête par génération pour tout le lot). */
	private function walk_counts( array $ids, $cap, $maxGen, $down ) {
		$ids   = array_values( array_unique( array_map( 'strval', $ids ) ) );
		$state = array();
		foreach ( $ids as $id ) {
			$state[ $id ] = array( 'seen' => array( $id => true ), 'front' => array( $id ), 'n' => 0 );
		}
		for ( $g = 1; $g <= $maxGen; $g++ ) {
			$union = array();
			foreach ( $state as $s ) {
				foreach ( $s['front'] as $x ) {
					$union[ $x ] = true;
				}
			}
			if ( ! $union ) {
				break;
			}
			$map = array();
			foreach ( array_chunk( array_keys( $union ), 400 ) as $chunk ) {
				$chunk = array_map( 'strval', $chunk );
				if ( $down ) {
					foreach ( $this->children( $chunk ) as $par => $list ) {
						foreach ( $list as $c ) {
							$map[ (string) $par ][] = $c[0];
						}
					}
				} else {
					foreach ( $this->parents( $chunk ) as $ch => $pp ) {
						$map[ (string) $ch ] = array_values( array_filter( $pp ) );
					}
				}
			}
			foreach ( $state as $id => &$s ) {
				$next = array();
				foreach ( $s['front'] as $x ) {
					foreach ( isset( $map[ $x ] ) ? $map[ $x ] : array() as $y ) {
						$y = (string) $y;
						if ( '' !== $y && ! isset( $s['seen'][ $y ] ) ) {
							$s['seen'][ $y ] = true;
							$s['n']++;
							$next[] = $y;
						}
					}
				}
				$s['front'] = $s['n'] >= $cap ? array() : $next;
			}
			unset( $s );
		}
		$out = array();
		foreach ( $state as $id => $s ) {
			$out[ $id ] = min( (int) $cap, (int) $s['n'] );
		}
		return $out;
	}

	/** Année et date du mariage d'un couple : [ année, date complète ] (chaînes vides si inconnue). */
	private function marriage_of( $a, $b ) {
		if ( null === $a || null === $b || '' === (string) $a || '' === (string) $b ) {
			return array( '', '' );
		}
		$u = $this->unions( array( (string) $a ) );
		foreach ( isset( $u[ (string) $a ] ) ? $u[ (string) $a ] : array() as $x ) {
			if ( (string) $x[1] === (string) $b && ( $x[3] || $x[4] ) ) {
				return array( $x[3], $x[4] );
			}
		}
		return array( '', '' );
	}

	/**
	 * Une étape de l'arbre interactif : la personne, ses parents (avec le nombre de leurs ancêtres)
	 * et ses enfants (avec le nombre de leurs descendants).
	 *
	 * @return array|null
	 */
	public function node( $id ) {
		$id  = (string) $id;
		$par = $this->parents( array( $id ) );
		$fm  = isset( $par[ $id ] ) ? $par[ $id ] : array( null, null );
		$ch  = $this->children( array( $id ) );
		$kid = array();
		foreach ( isset( $ch[ $id ] ) ? $ch[ $id ] : array() as $c ) {
			$kid[ $c[0] ] = true;
		}
		$kid  = array_map( 'strval', array_keys( $kid ) );
		$ids  = array_values( array_unique( array_merge( array( $id ), array_filter( $fm ), $kid ) ) );
		$pers = $this->persons( $ids );
		if ( ! isset( $pers[ $id ] ) ) {
			return null;
		}
		$weak = $this->weak_links( array_merge( array( $id ), $kid ) );
		$m    = $this->marriage_of( $fm[0], $fm[1] );
		// Pas de descendance dévoilée derrière une personne vivante ou privée masquée.
		$open = array();
		foreach ( $kid as $k ) {
			if ( empty( $pers[ $k ]['h'] ) ) {
				$open[] = $k;
			}
		}
		$desc = $open ? $this->desc_counts( $open ) : array();
		foreach ( $kid as $k ) {
			if ( ! isset( $desc[ $k ] ) ) {
				$desc[ $k ] = 0;
			}
		}
		return array(
			'id'      => $id,
			'persons' => $pers,
			'parents' => array( $fm[0], $fm[1] ),
			'marr'    => $m,
			'kids'    => $kid,
			'anc'     => (object) $this->anc_counts( array_filter( $fm ) ),
			'desc'    => (object) $desc,
			'weak'    => (object) $weak,
		);
	}

	/**
	 * Lieux de vie des ancêtres pour la carte des migrations.
	 *
	 * @return array [ personnes => [ id => [ nom, sexe, génération, lignée, [ [ lieu, année|null, type ] ] ] ], lieux, lignées ]
	 */
	public function migrations( $root, $asc, $lineGen, $spouses = false, $kids = false ) {
		$data = $this->build( $root, $asc, 0, false );
		if ( null === $data ) {
			return null;
		}
		$P    = $data['persons'];
		$lineGen = max( 1, min( 3, (int) $lineGen ) );
		$gen  = array();
		$line = array();
		$role = array();
		$ids  = array();
		foreach ( $data['anc'] as $g => $row ) {
			foreach ( $row as $i => $id ) {
				if ( null === $id || ! isset( $P[ $id ] ) || ! empty( $P[ $id ]['h'] ) || isset( $gen[ $id ] ) ) {
					continue;
				}
				$gen[ $id ]  = $g;
				$line[ $id ] = $g >= $lineGen ? ( $i >> ( $g - $lineGen ) ) : -1;
				$role[ $id ] = 0 === $g ? 'r' : 'a';
				$ids[]       = (string) $id;
			}
		}
		// Conjoint(s) et enfants de la personne de départ (facultatifs) : leur propre parcours, hors lignées.
		$extra = array();
		if ( $spouses ) {
			$un = $this->unions( array( (string) $root ) );
			foreach ( isset( $un[ (string) $root ] ) ? $un[ (string) $root ] : array() as $x ) {
				if ( '' !== (string) $x[1] ) {
					$extra[ (string) $x[1] ] = 's';
				}
			}
		}
		if ( $kids ) {
			$ch = $this->children( array( (string) $root ) );
			foreach ( isset( $ch[ (string) $root ] ) ? $ch[ (string) $root ] : array() as $c ) {
				$extra[ (string) $c[0] ] = 'c';
			}
		}
		$extra = array_diff_key( $extra, $gen );
		if ( $extra ) {
			foreach ( $this->persons( array_keys( $extra ) ) as $xid => $xp ) {
				if ( ! empty( $xp['h'] ) ) {
					continue;
				}
				$P[ $xid ]    = $xp;
				$gen[ $xid ]  = 's' === $extra[ $xid ] ? 0 : -1;
				$line[ $xid ] = 's' === $extra[ $xid ] ? -2 : -3;
				$role[ $xid ] = $extra[ $xid ];
				$ids[]        = (string) $xid;
			}
		}
		$lines = array();
		if ( isset( $data['anc'][ $lineGen ] ) ) {
			foreach ( $data['anc'][ $lineGen ] as $i => $id ) {
				$lines[ $i ] = ( null !== $id && isset( $P[ $id ] ) && empty( $P[ $id ]['h'] ) ) ? array( 'id' => $id, 'name' => trim( $P[ $id ]['ln'] . ' ' . $P[ $id ]['fn'] ), 'ln' => $P[ $id ]['ln'] ) : null;
			}
		}
		$ev = array();      // id => [ naissance, baptême, décès, sépulture, mariages ]
		foreach ( array_chunk( $ids, 400 ) as $chunk ) {
			$cols = 'personID, birthplace, birthdatetr, birthdate, deathplace, deathdatetr, deathdate'
				. ( $this->has_col( 'people', 'altbirthplace' ) ? ', altbirthplace, altbirthdatetr, altbirthdate' : '' )
				. ( $this->has_col( 'people', 'burialplace' ) ? ', burialplace, burialdatetr, burialdate' : '' );
			foreach ( $this->rows( "SELECT {$cols} FROM {$this->t('people')} WHERE gedcom = %s AND personID IN (" . $this->in( $chunk ) . ')', array_merge( array( $this->tree ), $this->idv( $chunk ) ) ) as $r ) {
				$one = function ( $pl, $tr, $raw ) {
					$pl = trim( (string) $pl );
					if ( '' === $pl ) {
						return null;
					}
					list( $y ) = self::dates( $tr, $raw );
					return array( $pl, '' === $y ? null : (int) $y );
				};
				$ev[ $r['personID'] ] = array(
					'b'   => $one( $r['birthplace'], $r['birthdatetr'], $r['birthdate'] ),
					'c'   => $one( isset( $r['altbirthplace'] ) ? $r['altbirthplace'] : '', isset( $r['altbirthdatetr'] ) ? $r['altbirthdatetr'] : '', isset( $r['altbirthdate'] ) ? $r['altbirthdate'] : '' ),
					'd'   => $one( $r['deathplace'], $r['deathdatetr'], $r['deathdate'] ),
					'u'   => $one( isset( $r['burialplace'] ) ? $r['burialplace'] : '', isset( $r['burialdatetr'] ) ? $r['burialdatetr'] : '', isset( $r['burialdate'] ) ? $r['burialdate'] : '' ),
					'm'   => array(),
				);
			}
			$in   = $this->in( $chunk );
			foreach ( $this->rows( "SELECT husband, wife, marrdate, marrdatetr, marrplace FROM {$this->t('families')} WHERE gedcom = %s AND marrplace <> '' AND (husband IN ($in) OR wife IN ($in))", array_merge( array( $this->tree ), $this->idv( $chunk ), $this->idv( $chunk ) ) ) as $r ) {
				list( $y ) = self::dates( $r['marrdatetr'], $r['marrdate'] );
				foreach ( array( $r['husband'], $r['wife'] ) as $x ) {
					if ( isset( $ev[ $x ] ) ) {
						$ev[ $x ]['m'][] = array( trim( (string) $r['marrplace'] ), '' === $y ? null : (int) $y );
					}
				}
			}
		}
		// Suite chronologique de chaque personne : naissance (ou baptême), mariages, décès (ou sépulture).
		$names  = array();
		$people = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $ev[ $id ] ) ) {
				continue;
			}
			$e   = $ev[ $id ];
			$seq = array();
			$b   = $e['b'] ? $e['b'] : $e['c'];
			if ( $b ) {
				$seq[] = array( $b[0], $b[1], 'b' );
			}
			usort( $e['m'], function ( $x, $y ) {
				return ( null === $x[1] ? 9999 : $x[1] ) - ( null === $y[1] ? 9999 : $y[1] );
			} );
			foreach ( $e['m'] as $m ) {
				$seq[] = array( $m[0], $m[1], 'm' );
			}
			$d = $e['d'] ? $e['d'] : $e['u'];
			if ( $d ) {
				$seq[] = array( $d[0], $d[1], 'd' );
			}
			if ( count( $seq ) < 1 ) {
				continue;
			}
			foreach ( $seq as $s ) {
				$names[ $s[0] ] = true;
			}
			$sx             = $P[ $id ]['s'];
			$people[ $id ] = array( 'n' => trim( $P[ $id ]['ln'] . ' ' . $P[ $id ]['fn'] ), 's' => $sx, 'g' => $gen[ $id ], 'l' => $line[ $id ], 'role' => $role[ $id ], 'by' => $P[ $id ]['by'], 'dy' => $P[ $id ]['dy'], 'pts' => $seq );
		}
		// Coordonnées des lieux (table places de TNG).
		$coords = array();
		foreach ( array_chunk( array_keys( $names ), 400 ) as $chunk ) {
			$chunk = array_map( 'strval', $chunk );
			foreach ( $this->rows( "SELECT place, latitude, longitude FROM {$this->t('places')} WHERE gedcom = %s AND place IN (" . $this->in( $chunk ) . ") AND latitude <> '' AND longitude <> ''", array_merge( array( $this->tree ), $this->idv( $chunk ) ) ) as $r ) {
				if ( is_numeric( $r['latitude'] ) && is_numeric( $r['longitude'] ) && ( 0.0 !== (float) $r['latitude'] || 0.0 !== (float) $r['longitude'] ) ) {
					$coords[ (string) $r['place'] ] = array( round( (float) $r['latitude'], 5 ), round( (float) $r['longitude'], 5 ) );
				}
			}
		}
		$index  = array();
		$places = array();
		$missing = array();
		foreach ( $people as $id => &$pp ) {
			$pts = array();
			foreach ( $pp['pts'] as $s ) {
				if ( ! isset( $coords[ $s[0] ] ) ) {
					$missing[ $s[0] ] = isset( $missing[ $s[0] ] ) ? $missing[ $s[0] ] + 1 : 1;
					continue;
				}
				if ( ! isset( $index[ $s[0] ] ) ) {
					$index[ $s[0] ] = count( $places );
					$places[]       = array( $s[0], $coords[ $s[0] ][0], $coords[ $s[0] ][1] );
				}
				$pts[] = array( $index[ $s[0] ], $s[1], $s[2] );
			}
			$pp['pts'] = $pts;
		}
		unset( $pp );
		arsort( $missing );
		return array(
			'persons' => $people,
			'places'  => $places,
			'lines'   => $lines,
			'missing' => $missing,
			'count'   => count( $ids ),
		);
	}

	/**
	 * Événements géolocalisés d'une personne (carte d'événements) : naissance, baptême, mariages, décès, sépulture,
	 * résidences (table des événements de TNG, si elle existe) et, en option, naissances des enfants.
	 * @return array|null [ person, events => [ [type, année, date, lieu (index), libellé] ], places, missing ]
	 */
	public function person_events( $id, $kids = false ) {
		$id = (string) $id;
		$P  = $this->persons( array( $id ) );
		if ( ! isset( $P[ $id ] ) || ! empty( $P[ $id ]['h'] ) ) {
			return null;
		}
		$me   = $P[ $id ];
		$cols = 'birthplace, birthdatetr, birthdate, deathplace, deathdatetr, deathdate'
			. ( $this->has_col( 'people', 'altbirthplace' ) ? ', altbirthplace, altbirthdatetr, altbirthdate' : '' )
			. ( $this->has_col( 'people', 'burialplace' ) ? ', burialplace, burialdatetr, burialdate' : '' );
		$r    = $this->rows( "SELECT {$cols} FROM {$this->t('people')} WHERE gedcom = %s AND personID = %s", array( $this->tree, $id ) );
		$r    = $r ? $r[0] : array();
		$ev   = array();   // [ type, année, date, lieu, libellé ]
		$add  = function ( $type, $place, $tr, $raw, $label = '', $key = '', $cause = '' ) use ( &$ev ) {
			$place = trim( (string) $place );
			list( $y, $f ) = self::dates( $tr, $raw );
			if ( '' === $place && '' === $y ) {
				return;
			}
			$ev[] = array( $type, '' === $y ? null : (int) $y, $f, $place, $label, 0, '', $cause, '', $key );
		};
		$g = function ( $k ) use ( $r ) {
			return isset( $r[ $k ] ) ? $r[ $k ] : '';
		};
		$add( 'b', $g( 'birthplace' ), $g( 'birthdatetr' ), $g( 'birthdate' ), '', $id . '|BIRT' );
		$add( 'c', $g( 'altbirthplace' ), $g( 'altbirthdatetr' ), $g( 'altbirthdate' ), '', $id . '|CHR' );
		// Mariages (avec le nom du conjoint) et enfants.
		$fam = $this->rows(
			"SELECT familyID, husband, wife, marrdate, marrdatetr, marrplace FROM {$this->t('families')} WHERE gedcom = %s AND (husband = %s OR wife = %s) ORDER BY marrdatetr, familyID",
			array( $this->tree, $id, $id )
		);
		$sp = array();
		foreach ( $fam as $f ) {
			$sp[ $f['familyID'] ] = (string) $f['husband'] === $id ? (string) $f['wife'] : (string) $f['husband'];
		}
		$spP = $sp ? $this->persons( array_values( array_filter( $sp ) ) ) : array();
		foreach ( $fam as $f ) {
			$o    = $sp[ $f['familyID'] ];
			$name = ( '' !== $o && isset( $spP[ $o ] ) && empty( $spP[ $o ]['h'] ) ) ? trim( $spP[ $o ]['fn'] . ' ' . $spP[ $o ]['ln'] ) : '';
			$add( 'm', $f['marrplace'], $f['marrdatetr'], $f['marrdate'], $name, $f['familyID'] . '|MARR' );
		}
		if ( $kids && $fam ) {
			$ch  = $this->children( array( $id ) );
			$cid = array();
			foreach ( isset( $ch[ $id ] ) ? $ch[ $id ] : array() as $c ) {
				$cid[] = $c[0];
			}
			$cp = $cid ? $this->persons( $cid ) : array();
			foreach ( $cid as $c ) {
				if ( isset( $cp[ $c ] ) && empty( $cp[ $c ]['h'] ) && ( '' !== $cp[ $c ]['bp'] || '' !== $cp[ $c ]['by'] ) ) {
					$ev[] = array( 'k', '' === $cp[ $c ]['by'] ? null : (int) $cp[ $c ]['by'], $cp[ $c ]['bf'], $cp[ $c ]['bp'], trim( $cp[ $c ]['fn'] . ' ' . $cp[ $c ]['ln'] ), 0, '', '', '', '' );
				}
			}
		}
		$warn = '';
		$std  = array();
		// Autres événements (table des événements de TNG) : tous ceux qui ont une date ET un lieu, pour la personne
		// et pour ses familles (divorce, second mariage, résidence, profession, recensement, émigration, etc.).
		try {
			$fids  = array_map( 'strval', array_keys( $sp ) );
			$ids   = array_merge( array( $id ), $fids );
			$skip  = array( 'BIRT', 'DEAT', 'BURI', 'CHR', 'BAPM', 'CREM' );
			$label = array(
				'OCCU' => 'Profession', 'RESI' => 'Résidence', 'DIV' => 'Divorce', 'CENS' => 'Recensement', 'EMIG' => 'Émigration',
				'IMMI' => 'Immigration', 'EDUC' => 'Études', 'GRAD' => 'Diplôme', 'NATU' => 'Naturalisation', 'MILI' => 'Service militaire',
				'RETI' => 'Retraite', 'WILL' => 'Testament', 'PROB' => 'Homologation', 'RELI' => 'Religion', 'CONF' => 'Confirmation',
				'FCOM' => 'Première communion', 'ENGA' => 'Fiançailles', 'MARB' => 'Publication des bans', 'MARC' => 'Contrat de mariage',
				'ANUL' => 'Annulation', 'EVEN' => 'Événement', 'PROP' => 'Propriété', 'DSCR' => 'Description', 'ORDN' => 'Ordination',
			);
			foreach ( $this->rows(
				"SELECT e.eventID, e.persfamID, e.eventdate, e.eventdatetr, e.eventplace, e.info, e.cause, t.tag, t.display FROM {$this->t('events')} e INNER JOIN {$this->t('eventtypes')} t ON t.eventtypeID = e.eventtypeID WHERE e.gedcom = %s AND e.persfamID IN (" . $this->in( $ids ) . ") ORDER BY e.eventdatetr LIMIT 400",
				array_merge( array( $this->tree ), $this->idv( $ids ) )
			) as $e ) {
				$tag = strtoupper( trim( (string) $e['tag'] ) );
				$cs = trim( (string) $e['cause'] );
				if ( in_array( $tag, $skip, true ) ) {
					if ( '' !== $cs ) {
						$std[ $e['persfamID'] . '|' . $tag ] = $cs;
					}
					continue;
				}
				if ( '' === trim( (string) $e['eventplace'] ) || '' === trim( (string) $e['eventdate'] ) ) {
					continue;
				}
				$ek   = $e['persfamID'] . '|' . $e['eventID'];
				$info = trim( (string) $e['info'] );
				if ( 'RESI' === $tag ) {
					$add( 'r', $e['eventplace'], $e['eventdatetr'], $e['eventdate'], $info, $ek, $cs );
				} elseif ( 'MARR' === $tag ) {
					$o = isset( $sp[ $e['persfamID'] ] ) ? $sp[ $e['persfamID'] ] : '';
					$n = ( '' !== $o && isset( $spP[ $o ] ) && empty( $spP[ $o ]['h'] ) ) ? trim( $spP[ $o ]['fn'] . ' ' . $spP[ $o ]['ln'] ) : '';
					$add( 'm', $e['eventplace'], $e['eventdatetr'], $e['eventdate'], $n, $ek, $cs );
				} else {
					$name = isset( $label[ $tag ] ) ? $label[ $tag ] : trim( (string) $e['display'] );
					$name = '' !== $name ? $name : $tag;
					$add( 'x', $e['eventplace'], $e['eventdatetr'], $e['eventdate'], $info, $ek, $cs );
					$ev[ count( $ev ) - 1 ][6] = $name;
				}
			}
		} catch ( Exception $e ) {
			$warn                 = $e->getMessage();
			$this->db->last_error = '';
		}
		// Doublons exacts (même type, date, lieu, libellé).
		$seen = array();
		$ev   = array_values( array_filter( $ev, function ( $e ) use ( &$seen ) {
			$k = $e[0] . '|' . $e[2] . '|' . $e[3] . '|' . $e[4] . '|' . ( isset( $e[6] ) ? $e[6] : '' );
			if ( isset( $seen[ $k ] ) ) {
				return false;
			}
			$seen[ $k ] = true;
			return true;
		} ) );
		$add( 'd', $g( 'deathplace' ), $g( 'deathdatetr' ), $g( 'deathdate' ), '', $id . '|DEAT' );
		$add( 'u', $g( 'burialplace' ), $g( 'burialdatetr' ), $g( 'burialdate' ), '', $id . '|BURI' );

		// Cause des événements de base (décès, etc.) et notes associées (notes non secrètes).
		foreach ( $ev as &$e ) {
			if ( '' === $e[7] && isset( $e[9] ) && '' !== $e[9] ) {
				$k = $e[9];
				if ( isset( $std[ $k ] ) ) {
					$e[7] = $std[ $k ];
				} elseif ( 'c' === $e[0] && isset( $std[ $id . '|BAPM' ] ) ) {
					$e[7] = $std[ $id . '|BAPM' ];
				}
			}
		}
		unset( $e );
		$notes = array();
		try {
			$sec = $this->has_col( 'notelinks', 'secret' ) ? ' AND nl.secret = 0' : '';
			foreach ( $this->rows(
				"SELECT nl.persfamID, nl.eventID, x.note FROM {$this->t('notelinks')} nl INNER JOIN {$this->t('xnotes')} x ON x.ID = nl.xnoteID AND x.gedcom = nl.gedcom WHERE nl.gedcom = %s AND nl.persfamID IN (" . $this->in( $ids ) . ")" . $sec . ' ORDER BY nl.ordernum LIMIT 600',
				array_merge( array( $this->tree ), $this->idv( $ids ) )
			) as $q ) {
				$t = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( str_replace( array( '<br>', '<br/>', '<br />', '</p>' ), ' ', (string) $q['note'] ) ), ENT_QUOTES, 'UTF-8' ) ) );
				if ( '' !== $t ) {
					$k             = $q['persfamID'] . '|' . $q['eventID'];
					$notes[ $k ]   = isset( $notes[ $k ] ) ? $notes[ $k ] . ' ' . $t : $t;
				}
			}
		} catch ( Exception $e ) {
			$this->db->last_error = '';
		}
		foreach ( $ev as &$e ) {
			if ( isset( $e[9] ) && isset( $notes[ $e[9] ] ) ) {
				$t    = $notes[ $e[9] ];
				$e[8] = function_exists( 'mb_substr' ) && mb_strlen( $t ) > 500 ? mb_substr( $t, 0, 500 ) . '…' : $t;
			} elseif ( 'c' === $e[0] && isset( $notes[ $id . '|BAPM' ] ) ) {
				$e[8] = $notes[ $id . '|BAPM' ];
			}
		}
		unset( $e );

		// Ordre chronologique ; sans année : après la naissance et avant le décès (d et u en dernier).
		$by  = '' === $me['by'] ? null : (int) $me['by'];
		$rank = array( 'b' => 0, 'c' => 1, 'm' => 2, 'r' => 2, 'k' => 2, 'x' => 2, 'd' => 8, 'u' => 9 );
		foreach ( $ev as $i => &$e ) {
			$yy     = null !== $e[1] ? $e[1] : ( 'd' === $e[0] || 'u' === $e[0] ? 9999 : ( null !== $by ? $by + 0.5 : 0 ) );
			$e[5]   = $yy * 10 + $rank[ $e[0] ] + $i / 1000;
		}
		unset( $e );
		usort( $ev, function ( $a, $b ) {
			return $a[5] <=> $b[5];
		} );
		// Coordonnées (table places).
		$names = array();
		foreach ( $ev as $e ) {
			if ( '' !== $e[3] ) {
				$names[ $e[3] ] = true;
			}
		}
		$coords = array();
		$chunk  = array_map( 'strval', array_keys( $names ) );
		if ( $chunk ) {
			foreach ( $this->rows( "SELECT place, latitude, longitude FROM {$this->t('places')} WHERE gedcom = %s AND place IN (" . $this->in( $chunk ) . ") AND latitude <> '' AND longitude <> ''", array_merge( array( $this->tree ), $this->idv( $chunk ) ) ) as $q ) {
				if ( is_numeric( $q['latitude'] ) && is_numeric( $q['longitude'] ) && ( 0.0 !== (float) $q['latitude'] || 0.0 !== (float) $q['longitude'] ) ) {
					$coords[ (string) $q['place'] ] = array( round( (float) $q['latitude'], 5 ), round( (float) $q['longitude'], 5 ) );
				}
			}
		}
		$index   = array();
		$places  = array();
		$missing = array();
		$out     = array();
		foreach ( $ev as $e ) {
			$pi = -1;
			if ( '' !== $e[3] ) {
				if ( isset( $coords[ $e[3] ] ) ) {
					if ( ! isset( $index[ $e[3] ] ) ) {
						$index[ $e[3] ] = count( $places );
						$places[]       = array( $e[3], $coords[ $e[3] ][0], $coords[ $e[3] ][1] );
					}
					$pi = $index[ $e[3] ];
				} else {
					$missing[ $e[3] ] = isset( $missing[ $e[3] ] ) ? $missing[ $e[3] ] + 1 : 1;
				}
			}
			$out[] = array( $e[0], $e[1], $e[2], $pi, $e[4], $e[3], isset( $e[6] ) ? $e[6] : '', isset( $e[7] ) ? $e[7] : '', isset( $e[8] ) ? $e[8] : '' );
		}
		arsort( $missing );
		return array(
			'person'  => array( 'id' => $id, 'name' => trim( $me['fn'] . ' ' . $me['ln'] ), 'by' => $me['by'], 'dy' => $me['dy'] ),
			'events'  => $out,
			'places'  => $places,
			'missing' => $missing,
			'warn'    => $warn,
		);
	}

	/** Recherche par nom (vivants/privés exclus quand ils sont masqués). */
	public function search( $q ) {
		$like = '%' . $this->db->esc_like( $q ) . '%';
		$priv = $this->hide ? ' AND living = 0 AND private = 0' : '';
		$rows = $this->rows(
			"SELECT personID, firstname, lastname, birthdatetr, deathdatetr FROM {$this->t('people')} WHERE gedcom = %s AND (CONCAT(lastname, ' ', firstname) LIKE %s OR CONCAT(firstname, ' ', lastname) LIKE %s OR personID = %s){$priv} ORDER BY lastname, firstname LIMIT 15",
			array( $this->tree, $like, $like, $q )
		);
		$out = array();
		foreach ( $rows as $r ) {
			list( $by ) = self::dates( $r['birthdatetr'], '' );
			list( $dy ) = self::dates( $r['deathdatetr'], '' );
			$out[]      = array( 'id' => $r['personID'], 'name' => trim( $r['lastname'] . ' ' . $r['firstname'] ), 'b' => $by, 'd' => $dy );
		}
		return $out;
	}
}
