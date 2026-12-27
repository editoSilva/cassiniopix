#!/bin/bash
# ------------------------------------------------------------------
# Instalação no Ubuntu: Docker + app (porta interna) + Nginx + SSL
#
# Uso (na pasta do projeto, no servidor):
#   sudo bash instalar-servidor.sh seudominio.com.br seu@email.com
#
# Antes de rodar: o DNS do domínio (e do www) precisa apontar
# para o IP deste servidor, senão o SSL falha.
# ------------------------------------------------------------------
set -e

DOMINIO="$1"
EMAIL="$2"
PROJETO_DIR="$(cd "$(dirname "$0")" && pwd)"

if [ -z "$DOMINIO" ]; then
    echo "Uso: sudo bash instalar-servidor.sh dominio.com.br [email-para-ssl]"
    exit 1
fi
if [ "$EUID" -ne 0 ]; then
    echo "Rode com sudo."
    exit 1
fi

cd "$PROJETO_DIR"

# Porta interna do app (vem do .env, padrão 8000)
APP_PORT=$(grep -E '^APP_PORT=' .env 2>/dev/null | cut -d= -f2)
APP_PORT=${APP_PORT:-8000}

echo ">> Domínio: $DOMINIO | Porta interna do app: $APP_PORT"

# 1) Pacotes básicos
apt-get update
apt-get install -y nginx curl ca-certificates certbot python3-certbot-nginx

# 2) Docker (se ainda não tiver)
if ! command -v docker >/dev/null 2>&1; then
    echo ">> Instalando Docker..."
    curl -fsSL https://get.docker.com | sh
    systemctl enable --now docker
fi

# 3) Ajusta o .env para o domínio
if grep -qE '^APP_URL=' .env; then
    sed -i "s#^APP_URL=.*#APP_URL=https://$DOMINIO#" .env
else
    echo "APP_URL=https://$DOMINIO" >> .env
fi
grep -qE '^APP_PORT=' .env || echo "APP_PORT=$APP_PORT" >> .env
sed -i "s#^APP_ENV=.*#APP_ENV=production#" .env
sed -i "s#^APP_DEBUG=.*#APP_DEBUG=false#" .env

# 4) Sobe os containers
echo ">> Subindo containers..."
docker compose up -d --build

echo ">> Aguardando o app responder em 127.0.0.1:$APP_PORT ..."
for i in $(seq 1 60); do
    if curl -s -o /dev/null "http://127.0.0.1:$APP_PORT"; then
        echo ">> App respondendo."
        break
    fi
    sleep 5
done

# 5) Configuração do Nginx
CONF="/etc/nginx/sites-available/$DOMINIO"
cat > "$CONF" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMINIO www.$DOMINIO;

    client_max_body_size 100M;

    access_log /var/log/nginx/$DOMINIO.access.log;
    error_log  /var/log/nginx/$DOMINIO.error.log;

    location / {
        proxy_pass http://127.0.0.1:$APP_PORT;
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header X-Forwarded-Host \$host;
        proxy_set_header X-Forwarded-Port \$server_port;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_read_timeout 300;
    }
}
EOF

ln -sf "$CONF" "/etc/nginx/sites-enabled/$DOMINIO"
rm -f /etc/nginx/sites-enabled/default

nginx -t
systemctl enable nginx
systemctl reload nginx

# 6) Firewall (só mexe se o ufw já estiver ativo)
if command -v ufw >/dev/null 2>&1 && ufw status | grep -q "Status: active"; then
    ufw allow 'Nginx Full'
fi

# 7) SSL (HTTPS) com Let's Encrypt
if [ -n "$EMAIL" ]; then
    echo ">> Gerando certificado SSL..."
    certbot --nginx --non-interactive --agree-tos --redirect \
        -m "$EMAIL" -d "$DOMINIO" -d "www.$DOMINIO" \
      || echo "!! SSL falhou. Confira se o DNS de $DOMINIO e www.$DOMINIO aponta para este servidor e rode:
   sudo certbot --nginx -d $DOMINIO -d www.$DOMINIO"
else
    echo ">> Sem e-mail informado: SSL não foi gerado. Para gerar depois:"
    echo "   sudo certbot --nginx -d $DOMINIO -d www.$DOMINIO"
fi

docker compose exec -T app php artisan optimize:clear || true
docker compose exec -T app php artisan migrate --force || echo "!! O banco não terminou de atualizar. Rode: docker compose exec app php artisan migrate --force"

echo ""
echo "=============================================="
echo " Pronto!  https://$DOMINIO"
echo " App interno: http://127.0.0.1:$APP_PORT"
echo " Logs nginx:  /var/log/nginx/$DOMINIO.error.log"
echo " Logs app:    docker compose logs -f app"
echo "=============================================="
