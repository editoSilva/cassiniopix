#!/bin/bash
# ------------------------------------------------------------------
# Atualiza o site no servidor com a branch main do GitHub.
#
# Uso (na pasta do projeto, no servidor):
#   sudo bash atualizar-servidor.sh
#
# Faz backup do .env e do banco, baixa o código, roda as migrations
# e sincroniza os jogos da PlayFiver. Não importa o cassinopix.sql:
# jogadores e saldos do servidor são mantidos.
# ------------------------------------------------------------------
set -euo pipefail

BRANCH="main"
ETAPA="inicio"
BACKUP_DIR=""

artisan() { docker exec setup-php php artisan "$@"; }

ao_sair() {
    local codigo=$?
    # O .env nunca pode ficar faltando, mesmo se algo falhar no meio
    if [ -n "$BACKUP_DIR" ] && [ -f "$BACKUP_DIR/env" ] && ! cmp -s "$BACKUP_DIR/env" .env; then
        cp -p "$BACKUP_DIR/env" .env
    fi
    [ "$codigo" -eq 0 ] && return

    echo
    echo "!! A atualização falhou (etapa: $ETAPA)."
    case "$ETAPA" in
        manutencao|codigo)
            artisan up >/dev/null 2>&1 || true
            echo "!! O código não foi trocado e o site voltou ao ar como estava."
            ;;
        banco)
            echo "!! O site ficou em MANUTENÇÃO, porque o código mudou mas o banco não terminou."
            echo "!! Corrija o erro acima e rode este script de novo."
            ;;
    esac
    [ -n "$BACKUP_DIR" ] && echo "!! Backups em: $BACKUP_DIR"
    return 0
}

main() {
    [ -f artisan ] || cd "$(dirname "${BASH_SOURCE[0]}")"
    if [ ! -f artisan ] || [ ! -d .git ]; then
        echo "Rode dentro da pasta do projeto (onde ficam o arquivo artisan e a pasta .git)."
        exit 1
    fi
    [ -s .env ] || { echo "O arquivo .env não existe ou está vazio."; exit 1; }

    local atual
    atual=$(git symbolic-ref --short -q HEAD || echo "nenhuma")
    if [ "$atual" != "$BRANCH" ]; then
        echo "O servidor está na branch '$atual', e não na '$BRANCH'. Nada foi alterado."
        exit 1
    fi
    trap ao_sair EXIT

    echo ">> 1/6 Verificando o banco"
    local tabelas
    tabelas=$(docker exec setup-mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -N -e "SHOW TABLES" "$MYSQL_DATABASE"' | wc -l)
    if [ "$tabelas" -lt 50 ]; then
        echo "O banco tem só $tabelas tabelas (o esperado é 50 ou mais). Importe o cassinopix.sql antes. Nada foi alterado."
        exit 1
    fi

    echo ">> 2/6 Baixando a lista de mudanças"
    git fetch origin "$BRANCH"

    echo ">> 3/6 Fazendo backup do .env e do banco"
    BACKUP_DIR="$HOME/backups-smallballbet/$(date +%Y%m%d-%H%M%S)"
    mkdir -p "$BACKUP_DIR"
    chmod 700 "$HOME/backups-smallballbet" "$BACKUP_DIR"
    cp -p .env "$BACKUP_DIR/env"
    ETAPA="manutencao"
    artisan down --retry=30
    docker exec setup-mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --no-tablespaces "$MYSQL_DATABASE"' > "$BACKUP_DIR/banco.sql"
    if ! tail -n 1 "$BACKUP_DIR/banco.sql" | grep -q 'Dump completed'; then
        echo "O backup do banco saiu incompleto."
        exit 1
    fi

    echo ">> 4/6 Atualizando o código"
    ETAPA="codigo"
    # Enquanto o .env ainda for versionado aqui, a cópia local impediria o merge
    if git ls-files --error-unmatch .env >/dev/null 2>&1; then
        git checkout HEAD -- .env
    fi
    git merge --ff-only "origin/$BRANCH"
    ETAPA="banco"
    cp -p "$BACKUP_DIR/env" .env

    echo ">> 5/6 Atualizando o banco"
    docker exec setup-php composer install --no-interaction --prefer-dist --optimize-autoloader
    artisan optimize:clear
    artisan migrate --force
    # Deixa o painel mais rápido. Sem config:cache, porque o código lê o .env direto
    artisan filament:optimize || echo "!! O cache do painel não foi gerado. O site funciona igual, só o painel fica mais lento."

    echo ">> 6/6 Sincronizando os jogos da PlayFiver"
    artisan playfiver:sync || echo "!! Os jogos não foram sincronizados. Tente depois: docker exec setup-php php artisan playfiver:sync"

    artisan up
    ETAPA="fim"

    echo
    echo ">> Atualização concluída: $(git log -1 --format='%h %s')"
    echo ">> Backups em: $BACKUP_DIR"
    echo ">> Confira as chaves da PlayFiver em /dash, página API."
}

main "$@"
exit
