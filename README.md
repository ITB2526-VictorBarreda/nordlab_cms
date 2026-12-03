# NordLab CMS · WordPress + NordLab Sentiment

Projecte del mòdul 0376 (ASIXc 2nC, ITB) · Josué Amador, Marc Balastegui, Victor Barreda.

WordPress on-premise per a **NordLab Anàlisis Clínics** amb el plugin propi **NordLab Sentiment**:
captura cada comentari nou del blog de salut, n'analitza el sentiment amb una IA local (Ollama)
i publica una resposta automàtica de màxim 200 caràcters.

## Instal·lació ràpida (entorn de test)
```
cd test
cp .env.example .env
docker compose up -d --build
```
Obre `http://IP_DE_LA_VM`, instal·la WordPress i ves a **NordLab Sentiment → Configuració**.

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
| `prod/` | Producció HA: `vm1-db`, `vm2-vm3-web`, `vm4-lb-ia` |
| `docs/` | Guia pas a pas i diagrames |

Detall complet: [`docs/GUIA_PAS_A_PAS.md`](docs/GUIA_PAS_A_PAS.md)
