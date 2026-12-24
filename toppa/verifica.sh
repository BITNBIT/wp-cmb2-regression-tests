#!/usr/bin/env bash
# Confronta: nessuna correzione, filtro globale, toppa mirata, PR. Servono git, php con pdo_sqlite.
# Uso: toppa/verifica.sh [versione WordPress]. Lavora in una cartella temporanea e la cancella.
set -euo pipefail
WP=${1:-7.2}
QUI=$(cd "$(dirname "$0")" && pwd)
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
SQLITE=13cf432a976f8ef3e28e5058a3b8363a037b1fe4

prendi() { # url commit cartella
  git init -q "$3"; git -C "$3" fetch -q --depth "${4:-1}" "$1" "$2"; git -C "$3" checkout -q FETCH_HEAD
}
git clone -q -c advice.detachedHead=false --depth 1 -b "$WP" https://github.com/WordPress/WordPress.git "$T/wp"
prendi https://github.com/WordPress/sqlite-database-integration.git "$SQLITE" "$T/sqlite"
cp -rL "$T/sqlite/packages/plugin-sqlite-database-integration" "$T/wp/wp-content/plugins/sqlite-database-integration"
cp "$T/wp/wp-content/plugins/sqlite-database-integration/db.copy" "$T/wp/wp-content/db.php"
cat > "$T/wp/wp-config.php" <<'PHP'
<?php
foreach ( array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST' ) as $c ) { define( $c, 'lab' ); }
define( 'DB_CHARSET', 'utf8mb4' ); define( 'DB_COLLATE', '' );
define( 'WP_HTTP_BLOCK_EXTERNAL', true ); define( 'DISABLE_WP_CRON', true );
$table_prefix = 'wp_';
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
PHP
php -r 'define("WP_INSTALLING",true);$_SERVER["HTTP_HOST"]="localhost";$_SERVER["REQUEST_URI"]="/";require $argv[1]."/wp-load.php";require_once ABSPATH."wp-admin/includes/upgrade.php";function_exists("wp_mail");wp_install("Lab","lab","lab@example.org",false,"",wp_generate_password());' "$T/wp" >/dev/null

ko=0
prova() { # tema commit percorso
  prendi "https://github.com/italia/design-$1-wordpress-theme.git" "$2" "$T/$1-pr" 2
  cp -r "$T/$1-pr" "$T/$1-prima"; git -C "$T/$1-prima" checkout -q HEAD^
  misura "$1" "$T/$1-prima/$3" nessuna filtro toppa
  misura "$1" "$T/$1-pr/$3" pr
}
misura() { # nome cartella-CMB2 varianti...
  local nome=$1 c=$2 v r; shift 2
  for v in "$@"; do
    rm -rf "$T/wp/wp-content/mu-plugins"; mkdir "$T/wp/wp-content/mu-plugins"
    [ "$v" != toppa ] || cp "$QUI/cmb2-kses-wp72.php" "$T/wp/wp-content/mu-plugins/"
    r=$(php -d error_reporting=8191 -d display_errors=stderr "$QUI/verifica.php" "$T/wp" "$c" "$v")
    php -r '$r=json_decode($argv[2],true);$k=array_keys(array_filter($r["controlli"],fn($x)=>!$x));printf("%-7s WP %s CMB2 %-7s %-8s %d/%d kses %s%s\n",$argv[1],$r["wordpress"],$r["cmb2"],$r["variante"],count($r["controlli"])-count($k),count($r["controlli"]),$r["kses_globale"],$k?"  KO: ".implode(", ",$k):"");exit($k?1:0);' "$nome" "$r" || { [ "$v" != toppa ] || ko=1; }
  done
}
prova comuni 8f25350917d3246574b6dbc1abf343569a7bb8f3 inc/lib/CMB2
prova scuole 15382a51a1613ea5eb84499ddc4b002615d51ee8 inc/vendor/CMB2
# Con il plugin CMB2 attivo parte la copia più recente, non quella del tema.
prendi https://github.com/CMB2/CMB2.git c4d9cfa1a1a8707b22140a5bec1749b74f9829f0 "$T/plugin" # 2.13.5
prendi https://github.com/CMB2/CMB2.git 125c8e2bd035f8b3ff1f84d6dd30e04b6515f9a2 "$T/upstream" # CMB2#1592
misura plugin "$T/plugin" nessuna filtro toppa
misura '#1592' "$T/upstream" pr toppa
if [ "$WP" != 7.1 ]; then # Il danno da riparare nasce con la 7.2.
  rm -rf "$T/wp/wp-content/mu-plugins"
  for t in comuni:inc/lib/CMB2 scuole:inc/vendor/CMB2; do
    printf 'riparatore %s: ' "${t%%:*}"
    php -d display_errors=stderr "$QUI/../riparatore/verifica.php" "$T/wp" "$T/${t%%:*}-prima/${t#*:}" || ko=1
  done
fi
exit $ko
