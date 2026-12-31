# Document To Article

Joomla-extensie (5 en 6) die een document van Word (.docx), LibreOffice of OpenOffice (.odt), een pdf, een rekenblad (.xlsx, .ods, .csv) of een tekstbestand (.txt, .md) omzet naar een Joomla-artikel, of invoegt in een artikel dat al bestaat. Webpagina's (.html) kunnen ook, als een beheerder dat aanzet.

## Gebruik

1. Installeer `pkg_documenttoarticle.zip` via Systeem > Installeren > Extensies. Bijwerken gaat op dezelfde manier.
2. Ga naar Componenten > Document To Article, kies een bestand (.docx, .docm, .odt, .pdf, .xlsx, .xlsm, .ods, .csv, .md of .txt) en een categorie.
3. Het artikel opent in het gewone bewerkscherm. Het is nog niet gepubliceerd.
4. Is er iets met de afbeeldingen, dan zie je eerst het scherm Afbeeldingen nakijken.

Super Users en Administrators kunnen de extensie meteen gebruiken. Geef andere groepen, zoals Managers, het recht Beheertoegang bij Opties > Rechten.

## Invoegen in een bestaand artikel

Open het artikel in het beheer en gebruik in de editor de knop Document invoegen (bij TinyMCE onder CMS inhoud). De inhoud komt op de plek van de cursor; wat er al stond blijft staan. De titel van het document wordt dan een kop in de tekst.

- Afbeeldingen staan meteen op de site, ook als je het artikel daarna niet opslaat. Ruim ze dan op via Media.
- Ontbrekende afbeeldingen kun je na het opslaan toevoegen bij Componenten > Document To Article.
- De knop werkt alleen in het beheer, niet bij bewerken op de site zelf. Alleen wie de component mag gebruiken ziet hem.

## Wat komt mee

Koppen, vet en cursief, genummerde en geneste lijsten, tabellen, links, citaten, voetnoten en afbeeldingen. De titel komt uit het document, tenzij je er zelf een invult.
Is een titel in Word, LibreOffice of OpenOffice alleen met grotere of vette letters gemaakt, dan herkent de extensie die ook, zelfs onder een logo. Hetzelfde geldt voor koppen met grotere letters, maar alleen als het document geen enkele echte kop heeft. Een vette regel in gewone grootte midden in de tekst blijft een vette regel.
Formules uit Word, LibreOffice en OpenOffice worden tekst op één regel, zoals x=(-b±√(b²-4ac))/2a. De inhoudsopgave van Word blijft weg, omdat de paginanummers op een website niet kloppen.
Lettertypes, kleuren en kolommen neemt de extensie met opzet niet over: het artikel volgt de opmaak van de site.

Afbeeldingen komen in `images/documents/<alias>/`. Foto's breder dan 1600 pixels worden verkleind. Map en breedte staan onder Opties.

## Afbeeldingen nakijken

Dit scherm toont afbeeldingen die ontbreken, waarvan het bestand weg is, of die van een andere website komen. Bij die laatste kijkt je eigen browser of ze laden; de server bezoekt nooit een adres uit een document.

Kies de bestanden in één keer (ze vinden hun plek op naam) of per afbeelding. Ze komen op de goede plek in het artikel. Overslaan mag: het importscherm houdt een lijst bij van de laatste 20 artikelen waarin nog iets ontbreekt.

## Rekenbladen

Elk zichtbaar blad wordt een tabel; bij meer bladen komt de naam erboven als kop.

- Van formules komt de laatst berekende uitkomst mee, in de notatie van de cel (datum, bedrag, procent).
- Samengevoegde cellen, links, vet en cursief blijven. Kleuren, randen en voorwaardelijke opmaak niet.
- Verborgen bladen, rijen en kolommen blijven weg, ook rijen die door een filter verborgen zijn. Lege rijen en kolommen vallen weg.
- Grafieken en afbeeldingen komen niet mee; je krijgt daar een melding van.
- Bij .csv herkent de extensie het scheidingsteken en de tekenset (UTF-8, UTF-16 of Windows).
- Een tabel van meer dan 30.000 cellen wordt geweigerd. Oude .xls-bestanden ook: sla die op als .xlsx.

## Pdf

Een pdf legt alleen vast welke letters waar op de bladzijde staan. De extensie leidt koppen, alinea's, lijsten, tabellen, kolommen en voetnoten daaruit af. Dat gaat meestal goed, maar minder zeker dan bij Word. Heb je het Word-bestand nog, gebruik dan dat.

- **De pdf wordt in je eigen browser gelezen** en gaat zelf niet naar de server. Alleen de tekst en de afbeeldingen gaan erheen, en die controleert de server net zo streng als andere bestanden.
- Kop- en voetteksten, paginanummers en de inhoudsopgave vallen weg. Een watermerk dat schuin over de pagina staat ook.
- Grafieken en tekeningen komen als afbeelding mee.
- **Scans** hebben geen tekst. Zonder de losse uitbreiding voor tekstherkenning (zie hieronder) krijg je een melding als de hele pdf uit scans bestaat. Zijn het enkele pagina's, dan komen die als afbeelding in het artikel. Hetzelfde geldt voor pagina's met lettertypes die niet vertellen welke letters ze tonen.
- Een pdf met een wachtwoord en een pdf van meer dan 1000 bladzijden worden geweigerd.
- Er is een recente browser met JavaScript nodig. Getest in Chromium en Firefox 162, niet in Safari.

## Tekstherkenning voor scans (losse uitbreiding)

`plg_documenttoarticle_ocr.zip` is een aparte plugin van ongeveer 7,5 MB. Installeer hem na het basispakket (0.8.0 of hoger); hij staat dan meteen aan. Is de zip te groot voor je server, verhoog dan `upload_max_filesize` en `post_max_size`.

- **De scan wordt in je eigen browser gelezen** en gaat zelf niet naar de server. Er wordt ook niets van andere websites opgehaald. De herkende tekst en de foto's uit de scan gaan wel naar je site.
- Per pagina duurt het een paar seconden, op een oudere computer langer.
- Koppen, alinea's, kolommen, lijsten en foto's worden herkend. Een scheve, gekantelde of omgekeerde pagina wordt eerst rechtgezet.
- Tabellen met lijnen komen mee. Zonder lijnen lukt het vanaf drie rijen, als de kolommen recht onder elkaar staan; anders komt elke rij als gewone tekst in het artikel.
- Vet, cursief en links gaan verloren. Een kop die nauwelijks groter is dan de tekst, wordt een gewone alinea.
- Een pagina die niet goed te lezen is, zoals soms een inhoudsopgave, komt als afbeelding in het artikel.
- **Lees het resultaat altijd na.** Letters en cijfers kunnen verkeerd zijn; na het omzetten staat er welke pagina's herkend zijn. Handschrift werkt niet.
- Nederlands en Engels zitten erin. Voor een andere taal zet je het bestand (`deu.traineddata.gz` bijvoorbeeld) in `media/plg_documenttoarticle_ocr/languages`. Elke taal maakt het herkennen trager. Dit is niet getest met andere talen.

De plugin bevat [Tesseract.js 7.0.0](https://github.com/naptha/tesseract.js) (Apache-2.0) en taalbestanden van [Tesseract](https://github.com/tesseract-ocr/tessdata_best) (Apache-2.0) uit de npm-pakketten `@tesseract.js-data/nld` en `eng`. Samen valt de plugin onder GPL 3 of later.

Getest met zelfgemaakte scans: uitgeprinte pagina's zijn nagebootst met ruis, schaduw, scheefstand en lage scherpte. Er is niet getest met papier uit een echte scanner. Firefox 162 gaf voor gewone pdf's, scans en invoegen hetzelfde artikel als Chromium; Safari is niet getest. `tests/ocr.js` test de plugin op een site.

## Markdown

Een .md-bestand bevat zelf meestal geen afbeeldingen, het verwijst ernaar.

- Een afbeelding met een webadres blijft gelinkt in het artikel. De server haalt die nooit zelf op. De extensie noemt de websites, omdat die kunnen zien wie de pagina bekijkt en de afbeelding kunnen weghalen.
- Een afbeelding op de computer van de schrijver ontbreekt. De plek is in de tekst gemarkeerd als [omschrijving (bestand.jpg)].
- HTML in het bestand wordt nooit overgenomen: alleen de tekst en bekende opmaak blijven staan.
- Links naar andere bestanden, zoals `docs/uitleg.md`, worden gewone tekst.
- De instellingen boven aan het bestand (front matter) vallen weg; alleen de titel wordt gebruikt.

## Tekst (.txt)

Een tekstbestand legt geen opmaak vast. De extensie leidt die uit de regels af.

- Een lege regel begint een nieuwe alinea. Regels die een programma zelf heeft afgebroken, zoals in een oude e-mail, worden weer aan elkaar gezet; een adres of ondertekening houdt zijn eigen regels.
- Regels met een streepje, punt of nummer ervoor worden een lijst, ook met niveaus.
- Een korte regel in hoofdletters, of met een streep eronder, wordt een kop.
- Regels met tabs worden een tabel. Kolommen van spaties blijven staan zoals ze getypt zijn.
- Webadressen en e-mailadressen worden links.
- Tekensets: UTF-8, UTF-16 en Windows. Heel oude bestanden van DOS tonen verkeerde letters met accenten.

## Webpagina (.html)

**Staat standaard uit.** Zet het aan bij Componenten > Document To Article > Opties > Bestandssoorten. HTML kan scripts bevatten en vraagt daarom de meeste voorzichtigheid.

Voor een pagina die je zelf hebt opgeslagen, of die Word, LibreOffice of Google Docs heeft gemaakt.

- Scripts, menu's (`nav`), formuliervelden, ingesloten video's en verborgen tekst blijven weg. Geen enkel stuk HTML wordt letterlijk overgenomen: elke tag in het artikel schrijft de extensie zelf.
- Heeft de pagina één deel `main` of `article`, dan komt alleen dat deel mee. Anders komt de hele pagina mee, ook de voettekst.
- Vet, cursief, onderstreept en uitlijning komen mee, ook als ze in een stijl staan. Kleuren en lettertypes niet.
- Een tabel die alleen voor de indeling is, zoals in een nieuwsbrief, wordt gewone tekst.
- Afbeeldingen staan meestal in een map naast de pagina. Die voeg je toe in het scherm Afbeeldingen nakijken, allemaal tegelijk. Afbeeldingen van een website blijven gelinkt, net als bij Markdown.
- Links naar een andere pagina op dezelfde site worden gewone tekst, omdat het adres van die site niet in het bestand staat.
- Bij de HTML van LibreOffice kan in tekst met verschillende schriften een stukje opmaak wegvallen. Gebruik daar liever het .odt-bestand zelf.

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

Voor pdf zit [PDF.js 6.5.438](https://github.com/mozilla/pdf.js) van Mozilla erin (Apache-2.0), in `media/vendor/pdfjs`. Het zijn de bestanden uit het npm-pakket `pdfjs-dist` (map `legacy/build`), met `.js` in plaats van `.mjs` als extensie, omdat niet elke webserver `.mjs` goed doorgeeft. Apache-2.0 past bij GPL versie 3; samen valt het pakket daarom onder GPL 3 of later. Er is gekozen voor lezen in de browser omdat de server dan nooit een vreemde pdf hoeft te openen, en omdat PDF.js pagina's ook kan tekenen, wat voor grafieken en later voor scans nodig is.

## Waarom geen bestaand pakket voor Word en LibreOffice

Bekeken op 2026-12-30, op grond van documentatie en broncode; de pakketten zijn niet naast deze omzetter gedraaid.

| Pakket | Licentie | Waarom niet |
|---|---|---|
| [PHPWord](https://github.com/PHPOffice/PHPWord) | LGPL-3.0 | Onderhouden, maar groot (2,6 MB plus twee andere pakketten). De lezer voor .odt kent geen tabellen, afbeeldingen, links of voetnoten. |
| [elephant-php](https://github.com/endless-creativity/elephant-php) | BSD-2-Clause | Het beste alternatief: klein, onderhouden en streng voor vreemde bestanden. Maar alleen .docx, en het vraagt PHP 8.2 terwijl deze extensie vanaf 8.1 werkt. |
| [ophir.php](https://github.com/j6s/ophir.php) | LGPL-3.0 | Zet .odt om, maar laatste wijziging in 2018. |
| [lowrapper](https://github.com/mnvx/lowrapper) | MIT | Heeft LibreOffice op de server nodig; dat kan bij gewone webhosting meestal niet. |

## Vereisten

Joomla 5.0 of hoger, PHP 8.1 of hoger met de uitbreidingen zip en dom. Met gd worden grote foto's verkleind en bijgesneden; is er te weinig geheugen voor een foto, dan komt die in de oorspronkelijke maat mee.

Versie 1.2.0 is getest op Joomla 5.0.0 met PHP 8.1 in een submap, en op 5.4 en 6.2 met PHP 8.3, met de editors TinyMCE, CodeMirror en Geen. Op Joomla 5.0 werkten 0.7.0 tot en met 0.8.1 niet: met de knop in de editor kon je geen artikel meer openen.

## Licentie

GPL versie 3 of later, zie [LICENSE](LICENSE). De meegeleverde pakketten houden hun eigen licentie.

## Bouwen en testen

`./build.sh` maakt `dist/pkg_documenttoarticle.zip`. `tests/e2e.js` doorloopt het scherm met Playwright op een testsite; de voorwaarden staan bovenin het bestand.

Getest met bestanden die LibreOffice 24.2 en Apache OpenOffice 4.1.17 zelf hebben gemaakt, met en zonder macro's en wachtwoord, en met ruim 170 voorbeelddocumenten van pandoc en mammoth.

Ook getest met 152 openbare bestanden die Microsoft Word (2007 tot en met 2016 en nieuwer) zelf heeft opgeslagen: de testset van Apache POI en zeven documenten van SourceForge en een bibliotheek, waaronder een handleiding van 33 bladzijden. De tekst is per woord vergeleken met die van pandoc. De documenten zelf staan niet in deze repository.

Pdf is getest met ruim 1.100 test-pdf's van PDF.js en Apache POI, waaronder expres beschadigde, en met pdf's die LibreOffice uit echte Word-documenten maakte. Van een handleiding van 33 bladzijden kwamen alle 31 koppen en 17 afbeeldingen hetzelfde over als uit het Word-bestand zelf.

Voor versie 1.0.0 zijn daarnaast willekeurige documenten gemaakt met een eigen programma: 250 teksten, omgezet door pandoc en LibreOffice, en 200 rekenbladen. Ook zijn 199 kantoorbestanden en 75 pdf's uit de testsets van Apache Tika en ODF Toolkit omgezet. Uit de gegenereerde teksten ging geen tekst verloren.

Rekenbladen zijn getest met 351 Excel-bestanden uit de testset van Apache POI, waaronder expres beschadigde. De tabellen zijn per cel vergeleken met wat LibreOffice toont. De verschillen die overbleven zijn nagelopen; het gaat vooral om verborgen rijen, de schrijfwijze van datums en formules die LibreOffice opnieuw uitrekent.

Tekst en webpagina's (1.1.0) zijn getest met 60 gegenereerde documenten die pandoc en LibreOffice naar .txt en .html omzetten, met 70 bestanden uit de testsets van Apache Tika en ODF Toolkit, en met ruim 40 bestanden die het omzetten proberen te breken of te vertragen. Bij tekst ging geen woord verloren. De opbouw van Word en Google Docs is nagemaakt; er was geen pagina bij die deze programma's zelf hebben opgeslagen.
