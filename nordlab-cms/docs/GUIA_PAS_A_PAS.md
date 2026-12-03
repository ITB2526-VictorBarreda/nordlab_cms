# NordLab · P4 Part 2 · Guia pas a pas

Ordre de feina pensat per acabar ràpid. Cada bloc diu **què fer**, **les comandes** (una per línia) i **quina captura fer** (📸).
Recorda: a cada captura hi ha de sortir alguna cosa que identifiqui l'autoria (el prompt `admin@...`, el nom de la VM, la data/hora de la barra d'ISARD).

| Fase | Què | Exercici | Temps aprox. |
|---|---|---|---|
| 0 | Pujar el codi a GitHub | Ex2 (versionat) | 10 min |
| 1 | Entorn de test a ISARD + proves del plugin | Ex1 + Ex2 | 1 h 30 |
| 2 | Vídeo demo del plugin (3-5 min) | Ex1 | 20 min |
| 3 | Producció en alta disponibilitat (4 VMs) | Ex3 | 2 h |
| 4 | Memòria, Gantt, presentació i vídeo de reunió | Ex4 | 1 h 30 |

---

## FASE 0 · Repositori GitHub

1. Crea un repositori nou a GitHub: `nordlab-cms` (pot ser privat; afegeix-hi en Marc i en Josué).
2. Puja-hi **tot el contingut** de la carpeta `nordlab-cms` (botó *Add file → Upload files*, arrossegant les carpetes).
   Comprova que **no** hi ha cap fitxer `.env` (només `.env.example`).

📸 Captura del repositori a GitHub amb l'estructura de carpetes.

Estructura:
```
nordlab-cms/
├── Dockerfile               ← imatge pròpia
├── .dockerignore
├── plugin/nordlab-sentiment/ ← el plugin
├── mu-plugins/              ← activa el plugin automàticament
├── test/                    ← entorn de test (1 VM)
├── prod/                    ← producció HA (4 VMs)
└── docs/                    ← diagrames i aquesta guia
```

---

## FASE 1 · Entorn de test (Ex1 + Ex2)

Fes-ho a la VM de la Part 1 (2 vCPU / 4 GB va just però funciona; si en pots posar 6 GB, millor).

### 1.1 Aturar l'entorn de la Part 1
```
cd ~/nordlab-dev
docker compose down
```

### 1.2 Descarregar el projecte
```
cd ~
git clone https://github.com/EL_TEU_USUARI/nordlab-cms.git
cd ~/nordlab-cms/test
cp .env.example .env
nano .env
```
Canvia les contrasenyes i desa (Ctrl+O, Enter, Ctrl+X).

### 1.3 Construir la imatge pròpia
```
docker compose build
docker images
```
📸 **C1**: sortida del build acabada + `docker images` on es veu `nordlab/nordlab-cms` amb el tag `1.0.0`.

### 1.4 Arrencar tot l'entorn
```
docker compose up -d
docker compose ps
```
La primera vegada triga uns minuts: el contenidor `ollama-pull` descarrega el model (~500 MB).
```
docker compose logs ollama-pull
```
Quan surti `success`, comprova el model:
```
docker compose exec ollama ollama list
```
📸 **C2**: `docker compose ps` (db, ollama, wordpress, nginx en `Up`/`healthy`; ollama-pull `Exited (0)`) + `ollama list` amb `qwen3:0.6b`.

### 1.5 Comprovar que el CMS NO s'executa com a root
```
docker compose exec wordpress id
```
Ha de sortir `uid=33(www-data)`.
📸 **C3**: sortida de `id`.

### 1.6 Instal·lar WordPress
Obre el Firefox de la VM a `http://localhost` (ara entra pel port 80 de nginx, no pel 8080).
Idioma Català · Títol **NordLab** · usuari administrador propi.

### 1.7 Comprovar que el plugin ja està instal·lat i ACTIU
Tauler → **Extensions**. *NordLab Sentiment* ha de sortir **activat** sense haver fet clic a res
(l'activa el must-use plugin *NordLab · Activació automàtica*, que surt a la pestanya "Imprescindibles").
📸 **C4**: llista d'extensions.

### 1.8 Panell de configuració (Tasca 2)
Menú lateral → **NordLab Sentiment → Configuració**.
1. Revisa els paràmetres (llista de sentiments, api_url, model, prompts).
2. Clica **Provar connexió**: ha de sortir un missatge verd amb el temps de resposta.

📸 **C5**: panell de configuració complet (fes-ne 2 si no hi cap).
📸 **C6**: missatge verd de la prova de connexió.

### 1.9 Preparar els comentaris per a la demo
Tauler → **Configuració → Debat**: desmarca *"L'autor del comentari ha de tenir un comentari aprovat prèviament"*. Desa.
(Així els comentaris de visitants es publiquen directament i la resposta de la IA també.)

Crea una entrada del blog de salut: **"Com preparar-se per a una analítica de sang"** amb 2-3 línies de text. Publica-la.

### 1.10 Proves funcionals (Tasques 1, 3 i 4)
Obre una **finestra privada** (Ctrl+Maj+P), entra a l'entrada i deixa aquests comentaris d'un en un
(cada un triga 20-60 s: la pàgina es queda carregant mentre la IA treballa, és normal):

| # | Nom | Comentari | Sentiment esperat |
|---|---|---|---|
| 1 | Laura | Molt contenta amb l'atenció d'ahir, l'extracció va ser ràpida i gens dolorosa. Moltes gràcies! | alegria |
| 2 | Jordi | Fa una setmana que espero els resultats i ningú m'agafa el telèfon. Estic molt enfadat. | enuig / malestar |
| 3 | Marta | A quina hora obre el laboratori els dissabtes? | neutralitat |
| 4 | Pere | No sabia que calia estar en dejú per a l'analítica de colesterol, quina sorpresa! | sorpresa |

📸 **C7**: l'entrada amb els comentaris i, a sota de cada un, la resposta de **"Equip NordLab"**.
📸 **C8**: **NordLab Sentiment → Registres** (text capturat, sentiment, resposta, estat `completat`).
📸 **C9**: **Comentaris** del tauler amb la columna *Sentiment (IA)*.

Comprova la taula directament a la base de dades:
```
docker compose exec db mariadb -u wpuser -p wordpress
```
(posa la contrasenya `DB_PASSWORD` del .env) i dins de MariaDB:
```
SELECT id, comment_id, sentiment, status, LEFT(reply,60) FROM wp_nls_sentiment;
```
```
exit
```
📸 **C10**: resultat de la consulta.

### 1.11 Prova d'error controlat (punt fort per a l'oral)
```
docker compose stop ollama
```
Deixa un comentari nou. Es publica igualment, però a **Registres** surt amb estat `error` i el motiu.
📸 **C11**: fila amb error.
```
docker compose start ollama
```
Clica **Reprocessar** a la fila amb error → passa a `completat` i apareix la resposta.
📸 **C12**: fila reprocessada.

### 1.12 Prova de configuració editable
A **Configuració** canvia el *Nom de l'autor de les respostes* a `Atenció al pacient NordLab` i desa. Deixa un altre comentari: la resposta surt amb el nom nou (sense tocar codi).
📸 **C13**.

---

## FASE 2 · Vídeo demo del plugin (Ex1, 3-5 min)

Grava la pantalla (OBS o l'enregistrador del sistema) seguint aquest guió:

1. **(0:00)** Presentació: "Plugin NordLab Sentiment, captura els comentaris del blog de salut, n'analitza el sentiment amb Ollama i publica una resposta."
2. **(0:20)** Panell **Configuració**: ensenya la llista de sentiments, api_url, model i els dos prompts. Clica *Provar connexió*.
3. **(1:10)** Finestra privada: un usuari deixa un comentari (fes servir el de l'"enuig").
4. **(1:50)** Mentre carrega, explica: hook `comment_post` → es desa a `wp_nls_sentiment` → 1r prompt (sentiment) → 2n prompt (resposta).
5. **(2:20)** Es veu la resposta automàtica publicada sota el comentari.
6. **(2:40)** **Registres**: text capturat + etiqueta de sentiment + resposta.
7. **(3:10)** Consulta SQL a la terminal (`SELECT ... FROM wp_nls_sentiment`).
8. **(3:40)** Tancament.

---

## FASE 3 · Producció en alta disponibilitat (Ex3)

### 3.1 Crear les 4 VMs a ISARD
| VM | Nom (hostname) | Recursos | Què hi va |
|---|---|---|---|
| VM1 | `nl-db` | 2 vCPU · 2 GB | MariaDB principal + servidor NFS |
| VM2 | `nl-web1` | 2 vCPU · 2 GB | WordPress + plugin (la nostra imatge) |
| VM3 | `nl-web2` | 2 vCPU · 2 GB | WordPress + plugin (la nostra imatge) |
| VM4 | `nl-lb` | 2 vCPU · 4 GB | Nginx balancejador + Ollama + rèplica BBDD |

Totes 4 han d'estar a **la mateixa xarxa interna d'ISARD** (afegeix-los la mateixa xarxa personal/interna a *Editar → Hardware → Xarxes*). Pots clonar la VM de test per no haver de tornar a instal·lar Docker.

A **cada** VM (canvia el nom a cada una):
```
sudo hostnamectl set-hostname nl-db
ip a
sudo apt install -y openssh-server git
```
Apunta la IP de la xarxa interna de cada VM. Si canvien en reiniciar, posa IP fixa (veure annex A).

📸 **C14**: llistat de les 4 VMs a ISARD.

### 3.2 Preparar el fitxer .env (una sola vegada)
A la **VM1**:
```
cd ~
git clone https://github.com/EL_TEU_USUARI/nordlab-cms.git
cd ~/nordlab-cms/prod
cp .env.example .env
nano .env
```
- Posa les 4 IPs reals.
- Canvia les contrasenyes.
- Per a cada una de les 8 línies `WP_...` executa (en una altra terminal) i enganxa el resultat:
```
openssl rand -hex 32
```
Copia aquest mateix `.env` a les altres VMs (abans fes el `git clone` a cadascuna):
```
scp ~/nordlab-cms/prod/.env admin@IP_VM2:~/nordlab-cms/prod/.env
scp ~/nordlab-cms/prod/.env admin@IP_VM3:~/nordlab-cms/prod/.env
scp ~/nordlab-cms/prod/.env admin@IP_VM4:~/nordlab-cms/prod/.env
```

### 3.3 VM1 · nl-db: servidor NFS
```
sudo apt install -y nfs-kernel-server
sudo mkdir -p /srv/nfs/uploads
sudo chown 33:33 /srv/nfs/uploads
sudo cp ~/nordlab-cms/prod/vm1-db/exports /etc/exports
sudo nano /etc/exports
```
Posa les IPs de VM2 i VM3. Desa.
```
sudo exportfs -ra
sudo exportfs -v
```
(`33` és l'uid de `www-data` dins del contenidor: així WordPress pot escriure a l'NFS.)
📸 **C15**: `exportfs -v`.

### 3.4 VM1 · nl-db: base de dades principal
```
cd ~/nordlab-cms/prod/vm1-db
cp ../.env .env
docker compose up -d
docker compose ps
```
📸 **C16**: contenidor `db` en `healthy`.

### 3.5 VM4 · nl-lb: Ollama, rèplica i balancejador
```
cd ~/nordlab-cms/prod/vm4-lb-ia
cp ../.env .env
docker compose up -d
docker compose logs ollama-pull
docker compose ps
```
Comprova la rèplica:
```
docker compose exec db-replica mariadb -uroot -p -e "SHOW REPLICA STATUS\G"
```
Han de sortir `Slave_IO_Running: Yes` i `Slave_SQL_Running: Yes`.
📸 **C17**: `docker compose ps` de la VM4 + estat de la rèplica.

### 3.6 VM2 i VM3 · nodes web (fes-ho a les dues)
```
sudo apt install -y nfs-common
showmount -e IP_VM1
cd ~/nordlab-cms
docker build -t nordlab/nordlab-cms:1.0.0 .
cd ~/nordlab-cms/prod/vm2-vm3-web
cp ../.env .env
docker compose up -d
docker compose ps
```
Comprova que uploads és l'NFS de la VM1:
```
docker compose exec wordpress df -h /var/www/html/wp-content/uploads
```
📸 **C18** (a cada node): `docker compose ps` + `df -h` on surt `IP_VM1:/srv/nfs/uploads`.

> Si t'has equivocat d'IP al .env després d'arrencar, el volum NFS ja s'ha creat amb la IP dolenta:
> `docker compose down` → `docker volume rm nordlab-web_wp_uploads` → `docker compose up -d`.

### 3.7 Instal·lar WordPress per l'adreça del balancejador
Des del navegador: `http://IP_VM4` → instal·lació (títol NordLab). Només cal fer-ho un cop: els dos nodes comparteixen la BBDD.
Després: **NordLab Sentiment → Configuració** → l'api_url ja és `http://IP_VM4:11434/api/generate` → **Provar connexió**.
Torna a fer el pas 1.9 (Debat + entrada del blog).
📸 **C19**: prova de connexió OK en producció.

### 3.8 Proves d'alta disponibilitat
Totes des de la VM4 (o qualsevol VM).

**Prova 1 · El balancejador reparteix.** Executa 4 vegades:
```
curl -sI http://IP_VM4 | grep X-Servit-Per
```
Ha d'anar alternant `IP_VM2:8080` i `IP_VM3:8080`.
📸 **C20**.

**Prova 2 · Cau un node.** A la VM2:
```
cd ~/nordlab-cms/prod/vm2-vm3-web
docker compose stop wordpress
```
A la VM4, torna a executar 4 vegades el `curl` → ara sempre surt `IP_VM3:8080`.
Al navegador, la web continua funcionant: deixa un comentari → la IA respon.
📸 **C21**: `curl` només amb VM3 + web funcionant amb la VM2 aturada.

**Prova 3 · El node torna.** A la VM2:
```
docker compose start wordpress
```
Repeteix el `curl` → torna a alternar.
📸 **C22**.

**Prova 4 · Les dades persisteixen.**
- El comentari de la prova 2 es veu també quan et serveix la VM2 (mateixa BBDD).
- Puja una imatge a **Mèdia**. Comprova-la a tots dos nodes i a l'NFS:
```
docker compose exec wordpress ls /var/www/html/wp-content/uploads/2026/12
```
(a VM2 i VM3) i a la VM1:
```
ls /srv/nfs/uploads/2026/12
```
📸 **C23**: el mateix fitxer als 3 llocs.

**Prova 5 · La rèplica té les mateixes dades.** A la VM1:
```
cd ~/nordlab-cms/prod/vm1-db
docker compose exec db mariadb -uroot -p -e "SELECT COUNT(*) FROM wordpress.wp_nls_sentiment;"
```
A la VM4:
```
cd ~/nordlab-cms/prod/vm4-lb-ia
docker compose exec db-replica mariadb -uroot -p -e "SELECT COUNT(*) FROM wordpress.wp_nls_sentiment;"
```
El número ha de ser igual. 📸 **C24**.

---

## FASE 4 · Documentació i presentació (Ex4)

1. **Memòria**: fes servir `Memoria_del_projecte_v2.docx` (ja té els apartats 7-10 nous). Hi has d'afegir les captures on posa `[CAPTURA ...]`.
2. **Document de lliurament AP04**: `AP04_Respostes_NordLab.docx` té tots els textos per exercici. Enganxa les captures C1-C24 on toca.
3. **Gantt i eina de seguiment**: la Part 1 deia "sense eina". Per a la Part 2 feu servir **GitHub Projects** (al mateix repositori, pestanya *Projects → New project → Board*) amb les tasques de la taula de la memòria. 📸 captura del tauler.
4. **Vídeo de reunió (Google Meet, ~15 min, 5 min per persona)** · amb la rotació de rols proposada a la memòria:
   - **Marc (PM)**: nous requeriments del client, decisions, planificació i hores.
   - **Victor (Developer & QA)**: demo en directe del plugin (comentari → sentiment → resposta) i panell de configuració.
   - **Josué (SysAdmin & DevOps)**: Dockerfile, entorn de test, diagrama HA i prova aturant un node en directe.
5. **Presentació a classe**: tothom ha de saber explicar les tres preguntes típiques (veure annex B).

---

## Annex A · IP fixa a Ubuntu (si cal)
```
sudo nano /etc/netplan/60-nordlab.yaml
```
```yaml
network:
  version: 2
  ethernets:
    enp2s0:                       # nom de la interfície de la xarxa interna (ip a)
      addresses: [192.168.50.11/24]
```
```
sudo chmod 600 /etc/netplan/60-nordlab.yaml
sudo netplan apply
```

## Annex B · Preguntes que segur que us fan
- **Per què qwen3:0.6b?** És el model més petit dels proposats (~500 MB), funciona amb CPU a ISARD sense GPU, entén català i per classificar una etiqueta i escriure 200 caràcters n'hi ha prou. Desactivem el "raonament" (`think:false`) perquè respongui més ràpid. llama3.2:1b és l'alternativa si volem més qualitat.
- **Per què comentaris?** Al blog de salut és on els pacients expressen opinions i dubtes en text lliure. Una resposta immediata millora l'atenció sense tocar dades clíniques (no es demana ni es dona cap resultat).
- **Per què IA local i no ChatGPT?** Requisit on-premise i RGPD: el text dels pacients no surt dels nostres servidors.
- **Què passa si Ollama cau?** El comentari es publica igual, la fila queda en `error` amb el motiu i es pot reprocessar amb un botó.
- **Per què el plugin no va a l'NFS?** Va dins de la imatge: és idèntic als dos nodes i versionat. A l'NFS només hi van els fitxers que pugen els usuaris, que sí que canvien.
- **Per què les claus WP_* iguals als dos nodes?** WordPress signa les cookies de sessió amb aquestes claus; si són diferents, quan el balancejador et canvia de node et fa sortir.
- **Què és un SPOF que queda?** El balancejador i la BBDD principal són punts únics. Millores: segon balancejador amb IP virtual (keepalived) i promocionar la rèplica a principal si cau la VM1.
