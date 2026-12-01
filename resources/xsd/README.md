# Lokale Validierungsartefakte für CII

Die Originaldateien sind unverändert übernommen. Alle Schema-Imports
werden aus demselben lokalen Verzeichnis aufgelöst. Die XSD-Dateien
prüfen die XML-Struktur; Geschäftsregeln und PDF/A werden dadurch nicht
vollständig geprüft. Keine Laufzeitdownloads.

## Factur-X EN 16931

- Profil: Factur-X 1.09.2, EN 16931.
- Quelle: [atgp/factur-x, festgelegter Commit, xsd/factur-x/en16931](https://github.com/atgp/factur-x/tree/87539619871ad1316d7f19a431618353dcc08df2/xsd/factur-x/en16931).
- Dateigruppe: `factur-x/Factur-X_1.09.2_EN16931*.xsd`.
- Mitgelieferte Lizenz des Quellprojekts: [factur-x/LICENSE](factur-x/LICENSE).

## XRechnung CII

- XML-Syntax: UN/CEFACT CII 100.D16B, uncoupled code list schemas.
- Quelle: [ConnectingEurope/eInvoicing-EN16931, festgelegter Commit](https://github.com/ConnectingEurope/eInvoicing-EN16931/tree/b17b2695e5e3e021945c38658326b78a76f80f84/cii/schema).
- Dateigruppe: `xrechnung/CrossIndustryInvoice*_100pD16B.xsd`.
- UN/CEFACT-Urheberrechts- und Verbreitungshinweise sind in den
  unveränderten XSD-Dateien enthalten. Die Lizenz des Quellprojekts
  ist als [xrechnung/LICENSE.txt](xrechnung/LICENSE.txt) beigefügt.
- Die XRechnung-spezifischen fachlichen Regeln werden durch den
  [KoSIT-Validator](https://github.com/itplr-kosit/validator-configuration-xrechnung)
  mit der zur XRechnung-Version passenden Konfiguration geprüft.

Bei Profil-Updates die vollständige jeweilige Dateigruppe aus derselben
Version übernehmen, Herkunft und Schema-Pfade aktualisieren und die
Beispielrechnungen gegen die zugehörigen Geschäftsregeln prüfen.
