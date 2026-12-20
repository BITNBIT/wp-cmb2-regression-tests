# Regole di collaborazione

- Usa solo contenuti sintetici ed esegui le integrazioni su runner dedicati. Mai accettare URL di siti reali come bersaglio.
- Mantieni entrambe le versioni CMB2 isolate. Non cambiare i commit di riferimento senza documentare il confronto.
- Per una modifica ai controlli aggiungi un test che fallisca prima della correzione. Esegui `python -m unittest discover -s tests -v`.
- Segnala separatamente i risultati del browser e quelli del parser. Se Docker non è disponibile dichiara il limite. Non simulare il risultato del collaudo.
- Non inviare commenti, pull request o report a terzi senza autorizzazione del proprietario.
