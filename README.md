# NordLab CMS · WordPress + NordLab Sentiment

Projecte del mòdul 0376 (ASIXc 2nC, ITB) · Josué Amador, Marc Balastegui, Víctor Barreda.

WordPress on-premise per a **NordLab Anàlisis Clínics** amb el plugin propi **NordLab Sentiment**:
captura cada comentari nou del blog de salut, n'analitza el sentiment amb una IA local (Ollama, model gemma2:2b)
i publica una resposta automàtica de màxim 200 caràcters.

Imatge a Docker Hub: `vbarreda/nordlab-cms` (tags `1.0.0` i `latest`)

## Instal·lació (entorn de test)
```
git clone https://github.com/ITB2526-VictorBarreda/nordlab_cms.git
cd nordlab_cms/test
cp .env.example .env
nano .env
docker compose up -d --build
```
El contenidor `ollama-pull` descarrega el model indicat al `.env` i s'atura.
Després obre `http://IP_DE_LA_VM`, instal·la WordPress i ves a **NordLab Sentiment → Configuració**.

## Ús del plugin
1. Un visitant deixa un comentari a una entrada.
2. El plugin desa el text (màx. 500 caràcters) a la taula `wp_nls_sentiment`.
3. Envia el 1r prompt a Ollama → etiqueta de sentiment.
4. Envia el 2n prompt → resposta, que es publica com a resposta al comentari (autor "Equip NordLab").
5. Tot queda a **NordLab Sentiment → Registres** i a la columna *Sentiment (IA)* de **Comentaris**.

## Estructura
| Carpeta | Contingut |
|---|---|
| `Dockerfile` | Imatge `nordlab/nordlab-cms:1.0.0` (WordPress oficial + plugin, usuari no-root) |
| `plugin/nordlab-sentiment/` | Codi del plugin |
| `mu-plugins/` | Activa el plugin automàticament |
| `test/` | Docker Compose de test: nginx + wordpress + mariadb + ollama |
| `prod/` | Proposta d'alta disponibilitat (no desplegada) |
| `docs/` | Diagrames de l'arquitectura |
