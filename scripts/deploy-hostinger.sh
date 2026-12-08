#!/usr/bin/env bash
# Publica na Hostinger o código COMMITADO (padrão: HEAD) do tema gilda e dos mu-plugins, e as pastas de carga
# (scripts/, data/, docs/legal/, config/) em ~/gilda-deploy, fora da pasta pública.
#
# Uso:   ./scripts/deploy-hostinger.sh            # publica o HEAD
#        ./scripts/deploy-hostinger.sh <commit>   # publica outro commit/branch
#        SETUP=1 ./scripts/deploy-hostinger.sh    # também reaplica scripts/setup-store.php (semente: não desfaz o painel)
#
# Precisa no .env (fora do git): DEPLOY_SSH_HOST=usuario@ip  (e, se diferentes do padrão, DEPLOY_SSH_PORT,
# DEPLOY_SSH_KEY, DEPLOY_WP_PATH). Acesso por chave SSH (hPanel → Avançado → Acesso SSH → Chaves SSH).
#
# Só o que está no git vai para o servidor: arquivos locais fora do commit (ex.: gilda-tunnel.php) não sobem.
# Os mu-plugins da Hostinger (hostinger-*) no servidor são preservados.
set -euo pipefail
cd "$(dirname "$0")/.."
export MSYS_NO_PATHCONV=1

if [ -f .env ]; then set -a; . ./.env; set +a; fi
: "${DEPLOY_SSH_HOST:?defina DEPLOY_SSH_HOST no .env (ex.: u123456789@45.0.0.1)}"
PORT="${DEPLOY_SSH_PORT:-65002}"
KEY="${DEPLOY_SSH_KEY:-$HOME/.ssh/gilda_hostinger}"
WP_PATH="${DEPLOY_WP_PATH:-domains/mundogilda.com.br/public_html}"
REF="${1:-HEAD}"

if [ -n "$(git status --porcelain -- wp-content/themes/gilda wp-content/mu-plugins scripts data docs/legal config)" ]; then
  echo "Aviso: há mudanças não commitadas nessas pastas; só o commit $REF vai para o servidor."
fi
echo "==> Publicando $(git rev-parse --short "$REF") ($(git log -1 --format=%s "$REF"))"
git fetch -q origin 2>/dev/null || true
if ! git merge-base --is-ancestor "$(git rev-parse "$REF")" origin/main 2>/dev/null; then
  echo "Aviso: $REF ainda não está no GitHub (origin/main). Publique só o que já foi para a main."
fi

SSH=(ssh -i "$KEY" -p "$PORT" -o BatchMode=yes "$DEPLOY_SSH_HOST")
# 1) o pacote (só o commitado)
git archive --format=tar "$REF" wp-content/mu-plugins wp-content/themes/gilda scripts data docs/legal config |
  "${SSH[@]}" 'cat > ~/gilda-deploy.tar'
# 2) desempacota fora da pasta pública e copia tema e mu-plugins para o WordPress
"${SSH[@]}" "WP_PATH='$WP_PATH' SETUP='${SETUP:-}' REV='$(git rev-parse --short "$REF")' bash -s" <<'REMOTE'
set -euo pipefail
rm -rf ~/gilda-deploy.new && mkdir -p ~/gilda-deploy.new
tar -xf ~/gilda-deploy.tar -C ~/gilda-deploy.new && rm -f ~/gilda-deploy.tar
rm -rf ~/gilda-deploy && mv ~/gilda-deploy.new ~/gilda-deploy
cd ~/"$WP_PATH"
rsync -a --delete ~/gilda-deploy/wp-content/themes/gilda/ wp-content/themes/gilda/
rsync -a --delete --exclude='hostinger-*' ~/gilda-deploy/wp-content/mu-plugins/ wp-content/mu-plugins/
echo "$REV" > ~/gilda-deploy/REVISION
if [ -n "$SETUP" ]; then
  GILDA_DATA_DIR=~/gilda-deploy/data GILDA_LEGAL_DIR=~/gilda-deploy/docs/legal wp eval-file ~/gilda-deploy/scripts/setup-store.php 2>&1 | grep -v '^Warning: Undefined\|Deprecated' | tail -15
fi
wp rewrite flush --quiet 2>/dev/null || true
wp cache flush --quiet 2>/dev/null || true
echo "  tema ativo: $(wp theme list --status=active --field=name 2>/dev/null)"
echo "  publicado: $REV"
REMOTE
