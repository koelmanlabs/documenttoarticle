# Document To Article

Joomla-extensie (5 en 6) die een document van Word (.docx), LibreOffice of OpenOffice (.odt), of een Markdown-bestand (.md) omzet naar een Joomla-artikel, met foto's.

## Gebruik

1. Installeer `com_documenttoarticle.zip` via Systeem > Installeren > Extensies.
2. Ga naar Componenten > Document To Article, kies een bestand (.docx, .docm, .odt of .md) en een categorie.
3. Het artikel opent in het gewone bewerkscherm. Het is nog niet gepubliceerd.
4. Is er iets met de afbeeldingen, dan zie je eerst het scherm Afbeeldingen nakijken.

## Wat komt mee

Koppen, vet en cursief, genummerde en geneste lijsten, tabellen, links, citaten, voetnoten en afbeeldingen. De titel komt uit het document, tenzij je er zelf een invult.
Formules uit Word worden tekst op één regel, zoals x=(-b±√(b²-4ac))/2a. De inhoudsopgave van Word blijft weg, omdat de paginanummers op een website niet kloppen.
Lettertypes, kleuren en kolommen neemt de extensie met opzet niet over: het artikel volgt de opmaak van de site.

Afbeeldingen komen in `images/documents/<alias>/`. Foto's breder dan 1600 pixels worden verkleind. Map en breedte staan onder Opties.

## Afbeeldingen nakijken

Dit scherm toont afbeeldingen die ontbreken, waarvan het bestand weg is, of die van een andere website komen. Bij die laatste kijkt je eigen browser of ze laden; de server bezoekt nooit een adres uit een document.

Kies de bestanden in één keer (ze vinden hun plek op naam) of per afbeelding. Ze komen op de goede plek in het artikel. Overslaan mag: het importscherm houdt een lijst bij van de laatste 20 artikelen waarin nog iets ontbreekt.

## Markdown

Een .md-bestand bevat zelf meestal geen afbeeldingen, het verwijst ernaar.

- Een afbeelding met een webadres blijft gelinkt in het artikel. De server haalt die nooit zelf op. De extensie noemt de websites, omdat die kunnen zien wie de pagina bekijkt en de afbeelding kunnen weghalen.
- Een afbeelding op de computer van de schrijver ontbreekt. De plek is in de tekst gemarkeerd als [omschrijving (bestand.jpg)].
- HTML in het bestand wordt nooit overgenomen: alleen de tekst en bekende opmaak blijven staan.
- Links naar andere bestanden, zoals `docs/uitleg.md`, worden gewone tekst.
- De instellingen boven aan het bestand (front matter) vallen weg; alleen de titel wordt gebruikt.

## Wat niet

- Bijgesneden foto's worden ook op de site bijgesneden, maar alleen JPG en PNG. GIF, WebP, foto's boven 40 megapixel en JPG's met een draai-instelling komen in hun geheel mee, dus ook het verborgen deel. Dat geldt ook als GD op de server ontbreekt.
- Staat in een foto geen resolutie, dan kan het bijsnijden bij OpenOffice en LibreOffice een paar procent afwijken.
- Oude .doc-bestanden: sla ze eerst op als .docx of .odt.
- Documenten met een wachtwoord.
- Grafieken, SmartArt en afbeeldingen die een browser niet kan tonen (zoals EMF). Hun plek is in de tekst gemarkeerd; upload daar een schermafbeelding.

## Veiligheid

- **Macro's** (ook ActiveX en scripts) worden nooit uitgevoerd of overgenomen. De extensie herkent ze en meldt dat ze zijn weggelaten.
- **Beschadigde of vijandige bestanden** worden geweigerd: verwijzingen naar bestanden op de server (XXE), uitdijende XML, zipbommen, uitdijende tabellen en te lange documenten.
- **Niets wordt opgehaald** van internet of van de server; alleen wat in het bestand zelf zit telt mee.
- **Links** blijven alleen staan als ze met http, https, mailto of tel beginnen. HTML in het document wordt gewone tekst, en Joomla's tekstfilters gelden ook.
- **Afbeeldingen:** alleen echte JPG-, PNG-, GIF- en WebP-bestanden, onder een nieuwe naam. Uit JPG en PNG gaan verborgen gegevens weg, zoals de plek waar een foto is gemaakt. Uit GIF en WebP niet.
- **Tekst tussen accolades**, zoals `{loadposition x}`, kan door plugins worden uitgevoerd. De extensie waarschuwt daarvoor, maar haalt die niet weg.
- Alleen wie artikelen mag maken in de gekozen categorie kan importeren. Het artikel is nooit meteen gepubliceerd.

Dit is geen virusscanner. Het document zelf wordt niet bewaard op de site.

## Pakketten van anderen

Voor Markdown zit [Parsedown 1.8.0](https://github.com/erusev/parsedown) (MIT-licentie) erin: één bestand, onderhouden, met een eigen namespace zodat het andere extensies niet in de weg zit. Wat Parsedown maakt, gaat door dezelfde strenge opbouw als Word en LibreOffice.

## Waarom geen bestaand pakket voor Word en LibreOffice

Bekeken op 2026-12-30, op grond van documentatie en broncode; de pakketten zijn niet naast deze omzetter gedraaid.

| Pakket | Licentie | Waarom niet |
|---|---|---|
| [PHPWord](https://github.com/PHPOffice/PHPWord) | LGPL-3.0 | Onderhouden, maar groot (2,6 MB plus twee andere pakketten). De lezer voor .odt kent geen tabellen, afbeeldingen, links of voetnoten. |
| [elephant-php](https://github.com/endless-creativity/elephant-php) | BSD-2-Clause | Het beste alternatief: klein, onderhouden en streng voor vreemde bestanden. Maar alleen .docx, en het vraagt PHP 8.2 terwijl deze extensie vanaf 8.1 werkt. |
| [ophir.php](https://github.com/j6s/ophir.php) | LGPL-3.0 | Zet .odt om, maar laatste wijziging in 2018. |
| [lowrapper](https://github.com/mnvx/lowrapper) | MIT | Heeft LibreOffice op de server nodig; dat kan bij gewone webhosting meestal niet. |

## Vereisten

Joomla 5.0 of hoger, PHP 8.1 of hoger met de uitbreidingen zip en dom.

## Bouwen en testen

`./build.sh` maakt `dist/com_documenttoarticle.zip`. `tests/e2e.js` doorloopt het scherm met Playwright op een testsite; de voorwaarden staan bovenin het bestand.

Getest met bestanden die LibreOffice 24.2 en Apache OpenOffice 4.1.17 zelf hebben gemaakt, met en zonder macro's en wachtwoord, en met ruim 170 voorbeelddocumenten van pandoc en mammoth.

Ook getest met 152 openbare bestanden die Microsoft Word (2007 tot en met 2016 en nieuwer) zelf heeft opgeslagen: de testset van Apache POI en zeven documenten van SourceForge en een bibliotheek, waaronder een handleiding van 33 bladzijden. De tekst is per woord vergeleken met die van pandoc. De documenten zelf staan niet in deze repository.
