# WordPress · CMB2 regression tests

Laboratorio indipendente di BITNBIT per confrontare il salvataggio dei campi HTML con le versioni di CMB2 incluse nei temi italiani per Comuni e Scuole. Il progetto non è affiliato a Developers Italia.

## Risultati della [run 5](https://github.com/BITNBIT/wp-cmb2-regression-tests/actions/runs/50668397075)

WordPress 7.2, PHP 8.4.29, editor classico, due salvataggi su contenuto sintetico.

| Copia CMB2 | Prima | PR | PR con modifica al renderer |
|---|---|---|---|
| Comuni | 21/40 | 37/40 | 40/40 |
| Scuole | 21/40 | 37/40 | 40/40 |

Nel primo ciclo il percorso `C:\Documenti\Scuola` rimane nei metadati ma si perde nella textarea e in TinyMCE. Nel secondo ciclo manca anche nei metadati. Il candidato conserva il valore in entrambi i cicli passando una funzione identità a `escaped_value` al posto di `stripslashes` in `CMB2_Type_Wysiwyg.php`. La modifica riguarda solo la copia temporanea usata nel terzo confronto.

### Regola di visualizzazione retrocompatibile

La funzione identità della run 5 avrebbe mostrato `\"` e `\'` nei contenuti salvati in passato con slash in più. Il candidato attuale toglie gli slash solo se il valore **può** essere un output di `addslashes()`, cioè contiene esclusivamente le coppie `\'`, `\"`, `\\`, `\0`. Su questi valori il risultato è identico a `stripslashes`; se resta un backslash isolato, come in `C:\Documenti\Scuola`, il valore è già pulito e viene mostrato così com'è. Nessun contenuto oggi corretto cambia aspetto. Il campo `lab_legacy` verifica nel browser un valore preesistente salvato con slash in più: il candidato deve ottenere 10/10 oltre ai 40 controlli. Esito della [run 6](https://github.com/BITNBIT/wp-cmb2-regression-tests/actions/runs/50866020740) (WordPress 7.2, PHP 8.4): Comuni e Scuole con PR 37/40, candidato 40/40; contenuti preesistenti 10/10 in prima, PR e candidato. Patch: [Comuni](proposte/comuni.patch), [Scuole](proposte/scuole.patch), [CMB2 upstream](proposte/cmb2-upstream-1591.patch) sul ramo `develop` con test PHPUnit.

### Il filtro `wp_kses_force_legacy_parser`: correzione

Una versione precedente di questo README diceva che il filtro vale già `true` e che non è un'alternativa. **Era sbagliato.** Il valore `true` in `kses.php` è solo l'argomento di partenza: WordPress 7.2 lo porta a `false` in `wp-includes/default-filters.php`, riga 309. Forzarlo a `true` recupera gli attributi tra virgolette doppie, perché il percorso legacy toglie `\"` in `wp_kses_split2()`. Grazie a enrimk per la segnalazione nella [PR #515](https://github.com/italia/design-comuni-wordpress-theme/pull/515).

### Toppa temporanea mirata

[`toppa/cmb2-kses-wp72.php`](toppa/cmb2-kses-wp72.php) è un file da copiare in `wp-content/mu-plugins/`. Usa i filtri `cmb2_sanitize_{tipo}` di CMB2, quindi non modifica il tema, non richiede una sua release e non cambia il comportamento di kses nel resto del sito. Per toglierla si cancella il file.

Salvataggi reali con CMB2 in WordPress 7.2, post e pagine di opzioni, due cicli, 30 controlli sul database:

| Copia CMB2 | Nessuna correzione | Filtro globale | Toppa mirata | PR |
|---|---|---|---|---|
| Comuni (2.11.0) | 2/30 | 26/30 | 30/30 | 30/30 |
| Scuole (2.6.0) | 2/30 | 26/30 | 30/30 | 30/30 |

I 4 controlli che il filtro globale non supera riguardano gli attributi tra apici singoli, come `class='avviso'`, possibili quando si scrive HTML a mano. Lo stesso caso fallisce già con WordPress 7.1 senza correzioni. L'editor visuale normalmente scrive virgolette doppie.

#### Se sul sito c'è anche il plugin CMB2

Quando ci sono più copie di CMB2 parte la più recente. Con il plugin CMB2 2.13.5 attivo viene usato quello e non la copia dentro al tema, quindi la correzione delle PR #515 e #815 viene saltata. La 2.13.5 il difetto ce l'ha ancora: la correzione è proposta in [CMB2#1592](https://github.com/CMB2/CMB2/pull/1592).

La toppa funziona anche in questo caso, e può restare insieme alla correzione di CMB2 senza fare danni. Con WordPress 7.2:

| Copia CMB2 | Nessuna correzione | Toppa mirata | #1592 | #1592 e toppa |
|---|---|---|---|---|
| Plugin 2.13.5 | 2/30 | 30/30 | 30/30 | 30/30 |

Per ripetere la prova: `toppa/verifica.sh 7.2` (servono Git e PHP con `pdo_sqlite`).

#### Prova nei temi completi con Chrome

Con il tema attivo in WordPress 7.2 ogni editor visuale CMB2 della scheda viene riempito, salvato due volte come bozza e riletto (`toppa/verifica_tema.py`, eseguito in locale il 22 dicembre 2026, non in CI). Editor integri dopo il secondo salvataggio:

| Tema | Scheda | Nessuna correzione | Toppa mirata |
|---|---|---|---|
| Comuni 1.12.8 | Servizio | 0/12 | 12/12 |
| Comuni 1.12.8 | Luogo, Notizia, Evento | non provata | 5/5, 1/1, 3/3 |
| Scuole 2.18.3 | Servizio | 0/7 | 7/7 |
| Scuole 2.18.3 | Luogo, Evento, Struttura | non provata | 1/1, 1/1, 1/1 |

Nella scheda Servizio anche il filtro globale conserva tutti gli editor (12/12 e 7/7), perché l'editor visuale scrive virgolette doppie.

Limiti: non copre la REST API, gli altri plugin installati su un sito reale e le altre schede. La toppa non recupera i contenuti già corrotti (vedi sotto) e non tratta la perdita dei backslash in visualizzazione.

### Riparare i testi già rovinati

[`riparatore/ripara-cmb2-wp72.php`](riparatore/ripara-cmb2-wp72.php) è un plugin da amministratore, in **Strumenti → Ripara testi CMB2**.

1. Fai un backup del database e installa prima la toppa: finché i salvataggi rovinano i testi il plugin non ripara.
2. Copia il file in `wp-content/plugins/` e attivalo.
3. Controlla prima e dopo, spunta le righe e premi **Ripara i selezionati**. Le righe sicure sono già spuntate.
4. Se qualcosa non va, **Annulla** riporta i testi a prima, tranne quelli modificati nel frattempo. Alla fine puoi disattivare il plugin.

Legge solo i campi HTML registrati con CMB2 (contenuti, termini, utenti, opzioni, ripetibili e gruppi).

| Danno | Riparazione |
|---|---|
| Virgolette in più in classi, tabelle, id, indirizzi relativi, email | Sicura |
| Link al proprio sito senza `https:` | Sicura |
| Altri link senza schema, numeri di telefono | Da confermare: `https:` e `tel:` sono ipotesi |
| Classi, `rel`, `title` e `alt` con più parole | Resta solo la prima parola, le altre sono perse |
| `style` (per esempio testo centrato), indirizzi con uno spazio o con altri due punti | Persi: vanno rimessi a mano o da un backup. Alcuni non lasciano traccia e non vengono segnalati |

Verifica in CI con WordPress 7.2 e le copie CMB2 dei due temi: `riparatore/verifica.php` rovina i testi con il codice vero fino a cinque salvataggi, li ripara e li confronta con gli originali, 247 controlli per tema. La pagina è stata provata anche con Chrome nel tema Comuni, in locale. **Non è ancora stato provato su un sito reale**: usalo prima su una copia.

La run 5 risulta rossa perché richiedeva anche 40/40 sulla PR di riferimento. Da questo aggiornamento il job browser valuta il candidato e pubblica separatamente tutti i punteggi. Restano da verificare i temi completi, REST, campi ripetibili e contenuti preesistenti.

| Variante | Discussione | Modifica esaminata | Percorso isolato |
|---|---|---|---|
| comuni | [#514](https://github.com/italia/design-comuni-wordpress-theme/issues/514) | [PR #515](https://github.com/italia/design-comuni-wordpress-theme/pull/515) · `8f25350` | `inc/lib/CMB2` |
| scuole | [#814](https://github.com/italia/design-scuole-wordpress-theme/issues/814) | [PR #815](https://github.com/italia/design-scuole-wordpress-theme/pull/815) · `15382a5` | `inc/vendor/CMB2` |

L'obiettivo è verificare se i link HTTPS, la classe CSS, gli apostrofi, gli accenti, i backslash e le celle di una tabella restano leggibili dopo **due salvataggi consecutivi**. Sono usati un post sintetico, un campo textarea e un editor visuale TinyMCE.

## Materiale per la revisione

| Copia | Dati originali della run 5 | Diff proposto sul commit della PR |
|---|---|---|
| Comuni | [JSON](evidence/run-5/comuni.json) | [Patch](proposte/comuni.patch) |
| Scuole | [JSON](evidence/run-5/scuole.json) | [Patch](proposte/scuole.patch) |

I diff riguardano il codice CMB2 incluso in ciascuna PR. Per riprodurre la prova usa il runner qui sotto, che applica la modifica in una copia temporanea. La simulazione di stripslashes nel report è un calcolo separato. Per verificare la conservazione del percorso usa le colonne database, textarea e visual del campo lab_html.

## Partire da GitHub

In **Actions → CMB2 regression → Run workflow** seleziona il ramo che contiene questa versione. Come prima prova scegli WordPress 7.2 e PHP 8.4. I due casi vengono eseguiti uno alla volta sui runner GitHub. Scarica gli artefatti reports-comuni e reports-scuole. Ripeti con WordPress 7.1 per cercare regressioni di compatibilità. PHP 8.2 e 8.3 sono selezionabili se i relativi tag Docker sono disponibili.

Le PR interne eseguono anche i test browser con WordPress 7.2 e PHP 8.4. Su push a main e PR da fork girano solo test unitari, lint PHP e controllo di Compose.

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

Il codice di uscita è 0 se il candidato supera tutti i 40 controlli, 1 se ne fallisce almeno uno e 2 se il confronto non è completo. Se nessun caso passa da KO a OK, evita di attribuire un miglioramento alla patch.

## Contribuire

Per proporre una prova aggiungi un caso sintetico con risultato atteso. Includi versione di WordPress, PHP, identificativi Git e report. Rimuovi dati personali e dettagli locali dai log. Non commettere credenziali, installazioni complete o dati di enti reali.

Riferimenti: [CMB2 #1591](https://github.com/CMB2/CMB2/issues/1591), [wp_kses_post](https://developer.wordpress.org/reference/functions/wp_kses_post/), [update_metadata](https://developer.wordpress.org/reference/functions/update_metadata/).

Licenza del codice di questo repository: GPL-2.0-or-later. Le dipendenze conservano le proprie licenze.

## Diagnostica del percorso Windows

Il riepilogo di Actions contiene il rapporto anche quando il confronto segnala un errore. I 40 controlli originali rimangono invariati. In più due editor ricevono lo stesso campione. Il campo lab_html mantiene il normale comportamento CMB2. Il campo lab_control preserva soltanto il percorso sintetico C:\Documenti\Scuola durante la preparazione del valore. Non è una patch da applicare a un sito.

Per ogni salvataggio confrontare il testo nell'editor prima del clic, i metadati letti tramite WordPress, il valore osservato dal filtro CMB2 in fase di visualizzazione, il valore iniziale della textarea e il contenuto ricaricato in TinyMCE. La colonna di simulazione calcola separatamente l'effetto di stripslashes sul valore in ingresso. Non è una misura del risultato effettivo della funzione in produzione. Un dato assente resta n.d.

Se al primo salvataggio il percorso è presente nel database e in ingresso a CMB2, ma assente nella textarea solo per lab_html, la fase di visualizzazione è da approfondire. Se anche il controllo fallisce, non attribuire il problema a una singola funzione. Provare WordPress 7.1 e 7.2 con la stessa versione PHP. Non modificare la sanitizzazione e non usare questi esempi su dati reali.
