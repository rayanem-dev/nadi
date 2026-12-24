#!/bin/sh
# Tous les tests. NADI_DSN / NADI_USER / NADI_PASS : base de TEST (vidée). NADI_RAZ : commande qui la recrée vide.
set -e
cd "$(dirname "$0")/.."
export NADI_BASE_URL=http://127.0.0.1:8089 NADI_HTTP_TEST=1 NADI_DONNEES="$(mktemp -d)"
export NADI_JAWLA_ADMIN_KEY=cle-de-test-uniquement-0123456789abcdef
raz() { php -r '$p=new PDO(getenv("NADI_DSN"),getenv("NADI_USER"),getenv("NADI_PASS"));
  if(!str_contains(getenv("NADI_DSN"),"test"))exit(1); foreach($p->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $t)$p->exec("DROP TABLE `$t`");'; }
raz; php tests/metier.php
raz
php -S 127.0.0.1:8089 -t public >"$NADI_DONNEES/serveur.log" 2>&1 &
serveur=$!
trap 'kill $serveur' EXIT
sleep 1
php tests/console.php
raz
NADI_PASSE=motdepasse1 php app/installer.php essai "Salle d'essai" gerant
NADI_PASSE=motdepasse-editeur php app/installer.php --editeur editeur
php app/installer.php --demo
node tests/e2e.js
! grep -E "PHP (Fatal|Warning|Notice|Deprecated)" "$NADI_DONNEES/serveur.log"
