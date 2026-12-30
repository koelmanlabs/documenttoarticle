# Document To Article

Joomla-extensie (5 en 6) die een document van Word (.docx), LibreOffice of OpenOffice (.odt) omzet naar een Joomla-artikel, met foto's.

## Gebruik

1. Installeer `com_documenttoarticle.zip` via Systeem > Installeren > Extensies.
2. Ga naar Componenten > Document To Article, kies een bestand en een categorie.
3. Het artikel opent in het gewone bewerkscherm. Het is nog niet gepubliceerd.

## Wat komt mee

Koppen, vet en cursief, genummerde en geneste lijsten, tabellen, links, citaten, voetnoten en afbeeldingen. De titel komt uit het document, tenzij je er zelf een invult.
Lettertypes, kleuren en kolommen neemt de extensie met opzet niet over: het artikel volgt de opmaak van de site.

Afbeeldingen komen in `images/documents/<alias>/`. Foto's breder dan 1600 pixels worden verkleind. Map en breedte staan onder Opties.

## Wat niet

- Oude .doc-bestanden: sla ze eerst op als .docx of .odt.
- Documenten met een wachtwoord.
- Grafieken en SmartArt; de extensie meldt hoeveel er zijn overgeslagen.

## Veiligheid

Tekst wordt ontsmet volgens de tekstfilters van Joomla, alleen http-, https-, mail- en telefoonlinks blijven staan, en er gelden grenzen voor de grootte van wat er in het document zit. Alleen wie artikelen mag maken in de gekozen categorie kan importeren.

## Vereisten

Joomla 5.0 of hoger, PHP 8.1 of hoger met de uitbreidingen zip en dom.

## Bouwen en testen

`./build.sh` maakt `dist/com_documenttoarticle.zip`. `tests/e2e.js` doorloopt het scherm met Playwright op een testsite; de voorwaarden staan bovenin het bestand.
