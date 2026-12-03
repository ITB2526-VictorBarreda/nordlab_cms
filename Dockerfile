# =============================================================================
#  NordLab CMS · imatge pròpia = WordPress oficial + plugin NordLab Sentiment
#  Construir:   docker build -t nordlab/nordlab-cms:1.0.0 .
# =============================================================================

# Imatge base OFICIAL (Docker Official Image), la mateixa que vam fer servir a la Part 1.
# La deixem com a ARG per poder canviar la versió sense tocar el fitxer.
ARG WP_TAG=6-php8.2-apache
FROM wordpress:${WP_TAG}

# Metadades estàndard (OCI): qui l'ha fet, quina versió és, d'on surt.
LABEL org.opencontainers.image.title="nordlab-cms" \
      org.opencontainers.image.description="WordPress de NordLab amb el plugin NordLab Sentiment (IA local amb Ollama)" \
      org.opencontainers.image.version="1.0.0" \
      org.opencontainers.image.authors="Josué Amador, Marc Balastegui, Victor Barreda" \
      org.opencontainers.image.licenses="GPL-2.0-or-later"

# Una sola instrucció RUN = una sola capa:
#  1) Apache escolta al 8080: un usuari no-root no pot obrir ports < 1024.
#  2) Amaguem la versió d'Apache a les capçaleres i pàgines d'error.
#  3) Preparem wp-content/uploads amb propietari www-data (hi muntarem el volum / NFS).
RUN sed -ri 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
 && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf \
 && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-available/nordlab-security.conf \
 && a2enconf nordlab-security \
 && mkdir -p /var/www/html/wp-content/uploads \
 && chown -R www-data:www-data /var/www/html/wp-content

# Copiem el plugin dins el codi font de WordPress que porta la imatge (/usr/src/wordpress).
# En arrencar, l'entrypoint oficial el copia a /var/www/html: el plugin queda PREINSTAL·LAT.
COPY --chown=www-data:www-data plugin/nordlab-sentiment/ /usr/src/wordpress/wp-content/plugins/nordlab-sentiment/

# Must-use plugin que l'ACTIVA automàticament encara que la base de dades sigui nova.
COPY --chown=www-data:www-data mu-plugins/ /usr/src/wordpress/wp-content/mu-plugins/

# Valors per defecte NO sensibles. Les contrasenyes NO van aquí: es passen amb el fitxer .env.
ENV NLS_OLLAMA_URL=http://ollama:11434/api/generate \
    NLS_OLLAMA_MODEL=qwen3:0.6b

# A partir d'aquí el contenidor s'executa amb l'usuari sense privilegis www-data (no root).
USER www-data

EXPOSE 8080

# Docker marca el contenidor com "unhealthy" si WordPress no respon (per exemple si cau la BBDD).
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
  CMD curl -fsS -o /dev/null http://localhost:8080/wp-login.php || exit 1

# ENTRYPOINT i CMD s'hereten de la imatge oficial (docker-entrypoint.sh apache2-foreground).
