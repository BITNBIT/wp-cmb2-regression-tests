# WordPress · CMB2 regression tests

Laboratorio indipendente di BITNBIT per confrontare il salvataggio dei campi HTML con le versioni di CMB2 incluse nei temi italiani per Comuni e Scuole. Il progetto non è affiliato a Developers Italia.

**Stato iniziale** — I test unitari esercitano il confronto dei contenuti e la generazione del report. La prova in WordPress richiede un'esecuzione separata. Il repository non contiene risultati di collaudo dei due temi.

| Variante | Discussione | Modifica esaminata | Percorso isolato |
|---|---|---|---|
| comuni | [#514](https://github.com/italia/design-comuni-wordpress-theme/issues/514) | [PR #515](https://github.com/italia/design-comuni-wordpress-theme/pull/515) · `8f25350` | `inc/lib/CMB2` |
| scuole | [#814](https://github.com/italia/design-scuole-wordpress-theme/issues/814) | [PR #815](https://github.com/italia/design-scuole-wordpress-theme/pull/815) · `15382a5` | `inc/vendor/CMB2` |

L'obiettivo è verificare se i link HTTPS, la classe CSS, gli apostrofi, gli accenti, i backslash e le celle di una tabella restano leggibili dopo **due salvataggi consecutivi**. Sono usati un post sintetico, un campo textarea e un editor visuale TinyMCE.

## Partire da GitHub

In **Actions → CMB2 regression → Run workflow** seleziona il ramo main. Come prima prova scegli WordPress 7.2 e PHP 8.4. I due casi vengono eseguiti uno alla volta sui runner GitHub. Scarica gli artefatti reports-comuni e reports-scuole. Ripeti con WordPress 7.1 per cercare regressioni di compatibilità. PHP 8.2 e 8.3 sono selezionabili se i relativi tag Docker sono disponibili.

Su push e pull request girano solo test unitari, lint PHP e controllo della configurazione Compose. Un esito verde di questi controlli da solo non convalida la patch. I test browser richiedono l'avvio manuale.

## Esecuzione locale facoltativa

Servono Git, Python 3.11+, Docker con Compose v2 e accesso a GitHub e ai registri delle dipendenze. Su Windows usa Docker Desktop in modalità container Linux. Non servono credenziali WordPress né una copia del sito.

Test rapidi dalla radice del repository, senza installare librerie:

```powershell
py -3.11 -m unittest discover -s tests -v
```

Per la prova completa su Windows:

```powershell
py -3.11 -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements.txt
.\.venv\Scripts\python.exe -m playwright install chromium
.\.venv\Scripts\python.exe run.py comuni --wp 7.2 --php 8.4
.\.venv\Scripts\python.exe run.py scuole --wp 7.2 --php 8.4
```

Su Linux:

```sh
python3 -m venv .venv
.venv/bin/python -m pip install -r requirements.txt
.venv/bin/python -m playwright install --with-deps chromium
.venv/bin/python run.py comuni --wp 7.2 --php 8.4
.venv/bin/python run.py scuole --wp 7.2 --php 8.4
```

## Metodo e limiti

1. Il runner recupera il commit fissato e il suo genitore diretto. Verifica l'identificativo completo e che il diff riguardi solo CMB2_Sanitize.php. Se GitHub non rende più disponibile la revisione richiesta, la prova si interrompe.
2. Ogni revisione usa volumi nuovi, MariaDB e WordPress in un progetto Docker separato. Solo la porta web viene pubblicata su loopback con numero dinamico. La libreria viene caricata attraverso il piccolo plugin di laboratorio. Il tema completo, i suoi filtri, l'editor a blocchi e i siti degli enti rimangono fuori dalla prova.
3. Playwright compila un post nell'editor classico e salva due volte. Il runner verifica sia i metadati letti con le API WordPress sia i contenuti ricaricati nell'editor. Confronta il significato dei valori scelti, consentendo normali variazioni di markup. Una modifica dell'editor stesso può richiedere indagine.
4. I container e i volumi del progetto temporaneo vengono rimossi alla fine. In caso di interruzione forzata controlla eventuali progetti residui con `docker compose ls`. Il codice esterno e le immagini richiedono un ambiente di laboratorio dedicato. Le versioni minori delle immagini possono cambiare. Il report registra le versioni effettive.
5. Le API REST, i campi di gruppo, il recupero dei dati preesistenti e gli altri percorsi di salvataggio non sono coperti. Nessuna modifica viene inviata ai repository originali.

## Come leggere il report

In `reports/` ogni esecuzione scrive result.json, report.md e report.html. La chiave indica numero di salvataggio, campo, origine e controllo. Ogni revisione completata produce 40 osservazioni. I valori sono booleani e non contengono le password temporanee.

| Prima | Dopo | Interpretazione |
|---|---|---|
| KO | OK | Corretto nel caso osservato |
| OK | KO | Regressione da esaminare |
| KO | KO | Problema irrisolto o limite della fixture |
| OK | OK | Stabile, nessuna riproduzione del difetto in questo caso |

Il codice di uscita è 0 se tutti i controlli finali passano, 1 se ne fallisce almeno uno e 2 se il confronto non è completo. Se nessun caso passa da KO a OK, evita di attribuire un miglioramento alla patch.

## Contribuire

Per proporre una prova aggiungi un caso sintetico con risultato atteso. Includi versione di WordPress, PHP, identificativi Git e report. Rimuovi dati personali e dettagli locali dai log. Non commettere credenziali, installazioni complete o dati di enti reali.

Riferimenti: [CMB2 #1591](https://github.com/CMB2/CMB2/issues/1591), [wp_kses_post](https://developer.wordpress.org/reference/functions/wp_kses_post/), [update_metadata](https://developer.wordpress.org/reference/functions/update_metadata/).

Licenza del codice di questo repository: GPL-2.0-or-later. Le dipendenze conservano le proprie licenze.

## Diagnostica del percorso Windows

Il riepilogo di Actions contiene il rapporto anche quando il confronto segnala un errore. I 40 controlli originali rimangono invariati. In più due editor ricevono lo stesso campione. Il campo lab_html mantiene il normale comportamento CMB2. Il campo lab_control preserva soltanto il percorso sintetico C:\Documenti\Scuola durante la preparazione del valore. Non è una patch da applicare a un sito.

Per ogni salvataggio confrontare il testo nell'editor prima del clic, i metadati letti tramite WordPress, il valore osservato dal filtro CMB2 in fase di visualizzazione, il valore iniziale della textarea e il contenuto ricaricato in TinyMCE. La colonna di simulazione calcola separatamente l'effetto di stripslashes sul valore in ingresso. Non è una misura del risultato effettivo della funzione in produzione. Un dato assente resta n.d.

Se al primo salvataggio il percorso è presente nel database e in ingresso a CMB2, ma assente nella textarea solo per lab_html, la fase di visualizzazione è da approfondire. Se anche il controllo fallisce, non attribuire il problema a una singola funzione. Provare WordPress 7.1 e 7.2 con la stessa versione PHP. Non modificare la sanitizzazione e non usare questi esempi su dati reali.
