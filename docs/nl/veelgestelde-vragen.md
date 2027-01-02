# Veelgestelde vragen over DocumentToArticle (DTA)

[English version](../faq.md) · [Handleiding](handleiding.md)

## Voor je installeert

**Gaat mijn document naar een ander bedrijf?**
Nee. Alles gebeurt op je eigen site en in je eigen browser. Het enige contact met buiten is de updatecontrole die Joomla voor extensies doet.

**Heb ik een account of sleutel nodig?**
Nee.

**Moet Word of LibreOffice op de server staan?**
Nee. Gewone webhosting met PHP 8.1 is genoeg.

**Werkt het op Joomla 3 of 4?**
Nee, wel op Joomla 5 en 6.

**Lopen mijn bestaande artikelen gevaar?**
Een nieuw artikel wordt nooit vanzelf gepubliceerd. Voeg je een document in, dan blijft staan wat er al stond, en er verandert niets tot je opslaat.

## Gebruik

**Welk bestand geeft het beste resultaat?**
Het oorspronkelijke bestand van Word, LibreOffice of OpenOffice. Gebruik een pdf alleen als je dat niet meer hebt.

**De titel van mijn artikel is de naam van het bestand. Waarom?**
In het document was geen titel te herkennen. Vul bij het importeren zelf een titel in, of geef de eerste regel de stijl Titel of Kop 1.

**Mijn koppen zijn gewone tekst geworden.**
Geef ze in het document de stijl Kop 1, 2 of 3. Zodra een document één echte kop heeft, worden regels met grotere letters geen kop meer.

**Waarom zijn mijn lettertypes en kleuren weg?**
Met opzet. Het artikel volgt de stijl van je site, zodat al je artikelen er hetzelfde uitzien.

**Er ontbreekt een afbeelding.**
Ga naar Componenten > DocumentToArticle en klik op het artikel in de lijst met ontbrekende afbeeldingen. Daar kun je de afbeelding alsnog toevoegen.

**Kan ik meer documenten tegelijk omzetten?**
Ja. Kies meer dan één bestand, dan wordt elk document een eigen artikel. Aan een bestaand artikel voeg je één document tegelijk toe.

**Kan ik een oude website van HTML-pagina's overzetten naar Joomla?**
DocumentToArticle is gemaakt voor documenten. Het kan wel een losse webpagina lezen, maar dat staat standaard uit en moet een beheerder eerst toestaan. Kijk voor een hele website eens naar [HTML 2 Articles](https://extensions.joomla.org/extension/html-2-articles/) van Barnaby Dixon. Die betaalde extensie voor Joomla 5 en 6 is daarvoor gemaakt en zet veel pagina's tegelijk over. Wij hebben er geen banden mee en hebben die niet getest.

**Kunnen bezoekers of auteurs het op de site zelf gebruiken?**
Nee, alleen in het beheer.

**Hoe zet ik een document in een artikel dat al bestaat?**
Ga naar Componenten > DocumentToArticle en klik op Toevoegen aan bestaand artikel. Moet het midden in de tekst komen, gebruik dan de knop Document invoegen in de editor.

**Mijn document is aangepast. Moet ik een nieuw artikel maken?**
Nee. Kies op het dashboard Bestaand artikel bijwerken. Het artikel krijgt de nieuwe tekst en houdt zijn titel, adres en instellingen. Wat je zelf in de oude tekst had aangepast, gaat verloren.

**Ik zie de knop Document invoegen niet.**
Bij TinyMCE staat die onder CMS inhoud. Staat hij daar niet, kijk dan of je DocumentToArticle mag gebruiken, en of de plugin "Knop - DocumentToArticle" aanstaat bij Systeem > Beheren > Plugins.

**Waar staan de afbeeldingen?**
In `images/documents`, in een map met de naam van het artikel. Bij Opties kun je een andere map kiezen.

## Meldingen

**Het bestand is te groot.**
Je server bepaalt die grens. Vraag je hostingbedrijf om `upload_max_filesize` en `post_max_size` te verhogen, of maak de foto's in het document kleiner.

**Dit is een oud Word-document (.doc).**
Open het in Word of LibreOffice en sla het op als .docx.

**Het document heeft een wachtwoord.**
Sla het eerst op zonder wachtwoord.

**Bestanden van deze soort staan uit op deze site.**
Een beheerder kan ze toestaan bij Opties > Bestandssoorten. Webpagina's (.html) staan standaard uit.

**Deze pdf is waarschijnlijk een scan.**
Installeer de [tekstherkenning](handleiding.md#gescande-pdfs), of gebruik het oorspronkelijke document.

**In het document staat tekst tussen accolades.**
Joomla-plugins kunnen iets doen met tekst zoals `{loadposition x}`. Kijk na of die er hoort te staan.

## Scans

**Welke talen kan het lezen?**
Nederlands en Engels. Een andere taal kun je toevoegen door het bestand, zoals `deu.traineddata.gz`, in `media/plg_documenttoarticle_ocr/languages` te zetten. Dat is niet getest, en elke taal maakt het trager.

**De tekst zit vol fouten.**
Scan opnieuw met 300 dpi, recht en met genoeg contrast. Handschrift is niet te lezen.

**Het duurt lang.**
Je eigen computer doet het werk. Laat het tabblad open tot het klaar is.

## Problemen

**Mijn document komt niet goed over. Wat kan ik doen?**
[Meld het op GitHub](https://github.com/koelmanlabs/documenttoarticle/issues) en vertel met welk programma het document is gemaakt en wat er misgaat. Voeg als het kan een klein voorbeeld toe. Meldingen zijn openbaar, dus stuur niets mee wat privé is.

**Joomla zegt dat het niet kan controleren op updates.**
Je server moet raw.githubusercontent.com en github.com kunnen bereiken. Je kunt een nieuwe versie altijd zelf downloaden bij [Releases](https://github.com/koelmanlabs/documenttoarticle/releases) en over de oude heen installeren.

**Ik heb een beveiligingsprobleem gevonden.**
Meld dat niet openbaar. Zie [Reporting a security problem](../../SECURITY.md).
