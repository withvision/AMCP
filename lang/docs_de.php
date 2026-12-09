<?php
/**
 * In-app guide: how to talk to Audisto via MCP.
 * Structure: intro, steps, tip, limits, sections[{id,title,blurb,prompts[],requires?,affiliate?}].
 * Optional `requires` = Settings key (e.g. crawl_diff_enabled); section hidden when off.
 * Optional `affiliate` = "monitoring"|true with `{link}` in blurb (+ affiliate_label).
 */
return [
    'title' => 'So nutzt du den Audisto MCP',
    'lead' => 'Du sprichst mit deinem Crawl in natürlicher Sprache. Der Assistent ruft die Tools auf. Unten findest du Einstieg, Grenzen und viele Prompt-Ideen zum Kopieren. Nimm sie wörtlich oder verdreh sie: genau das ist der Sinn.',
    'cta_copy' => 'Prompt kopieren',
    'cta_copied' => 'Kopiert',
    'toc' => 'Inhalt',

    'how_title' => 'Kurz: so funktioniert’s',
    'how_body' => [
        'Du verbindest Claude, ChatGPT, Cursor, Gemini, Mistral oder Automations-Tools wie n8n, Activepieces, Windmill und Flowise mit dem MCP-Endpunkt (siehe Zugriff & Tokens).',
        'Im Chat fragst du in deiner Sprache. Der Client wählt die passenden Audisto-Tools (Crawls, Pages, Hints, Links, Cache, Aggregates …).',
        'Je präziser deine Frage (Crawl, Host, Seitentyp, Hint), desto nützlicher die Antwort. Du darfst nachhaken: „Zeig Beispiel-URLs“, „als Tabelle“, „als Audisto Scripting Language“.',
        'Experimentieren ist erwünscht: gleiche Frage anders formulieren, Cluster vorschlagen lassen, dann im Audisto-Frontend einfügen und neu crawlen.',
    ],

    'setup_title' => 'Einmal einrichten',
    'setup_steps' => [
        ['Audisto-Verbindung', 'API-Key und Passwort unter Audisto-Verbindung speichern und testen.'],
        ['Token oder OAuth', 'Unter Zugriff & Tokens ein persönliches Token erzeugen (typisch für Cursor, n8n, Activepieces, Windmill, Flowise). Oder bei ChatGPT/Claude.ai/Gemini/Mistral nur die MCP-URL eintragen und hier freigeben.'],
        ['Client verbinden', 'MCP-URL eintragen. Fertig, dann einfach fragen.'],
        ['Optional: Playground', 'Im Playground einzelne Tools roh ausprobieren, wenn du die API-Antwort sehen willst.'],
    ],

    'mindset_title' => 'Tipp zum Mindset',
    'mindset_body' => 'LLMs sind keine Wissensdatenbanken und können halluzinieren. Schau immer genau auf die gelieferten Audisto-Daten (Zahlen, URLs, Hints) und vertraue Antworten nicht blind. Der Assistent ist eine Hilfe und macht Fehler. Der MCP ersetzt auch nicht dein SEO-Urteil: er holt Daten und strukturiert sie. Gute Prompts sagen Ziel, Scope und Format: „Top 10“, „nach Seitentyp“, „mit Beispiel-URLs“, „als Audisto Scripting Language“. Wenn etwas fehlt: frag nach dem nächsten Schritt oder lass dir Cluster/Checks vorschlagen.',

    'quick_title' => 'Schnelle Einstiegsfragen',
    'quick_blurb' => 'Ideal zum Warmwerden: kopieren, absenden, dann nachschärfen.',
    'quick_prompts' => [
        'Liste meine letzten drei Crawls mit Datum, Crawl-ID und Anzahl gecrawlter HTML-Seiten.',
        'Gab es 404-Fehler in dem Crawl? Bitte Anzahl, Beispiel-URLs und von welchen internen Seiten darauf verlinkt wird.',
        'Gab es Rendering-bezogene Hints? Wenn ja, welche und wie viele Seiten sind betroffen?',
        'Kannst du mir den Main Content der Startseite aus dem Page Cache ausgeben (sichtbarer Text ohne Navigation)?',
        'Schau in die neuesten Crawl-Daten und schlag sinnvolle Cluster für meine Domain vor: nach technischen Templates und nach Navigationsstruktur, maximal 70 Vorschläge. Pro Cluster zwei Beispiel-URLs und alles als Audisto Scripting Language zum Einfügen ins Frontend.',
        'Welche Hints betreffen die meisten indexierbaren HTML-Seiten? Top 10 mit kurzer Erklärung, was ich tun sollte.',
    ],

    'sections' => [
        [
            'id' => 'tech',
            'title' => 'Technik und Crawl-Qualität',
            'blurb' => 'Statuscodes, Redirects, Canonicals, Robots, Hints: der klassische technische Health-Check.',
            'prompts' => [
                'Gib mir die zehn wichtigsten technischen Probleme dieses Crawls, nach Hints gruppiert und nach Seitentyp aufgeschlüsselt, mit Beispiel-URLs und was ich konkret tun muss.',
                'Finde alle Weiterleitungsketten und Redirect-Loops, nenne den jeweiligen Start- und Zielpunkt und woher intern darauf verlinkt wird.',
                'Welche indexierbaren Seiten haben ein falsches oder widersprüchliches Canonical, ein noindex oder eine Robots-Blockade, obwohl sie intern stark verlinkt sind?',
                'Liste alle Soft-404- und leere-Antwort-Hinweise und unterscheide klar zwischen echten 404 und „sieht aus wie Content, ist aber Fehler“.',
                'Mach mir aus dem aktuellen Crawl eine 15-Minuten-Prioritätenliste: die fünf Fixes mit dem besten Aufwand-Nutzen-Verhältnis, je mit Hint, Beispiel-URL und warum jetzt.',
            ],
        ],
        [
            'id' => 'links',
            'title' => 'Interne Verlinkung und Struktur',
            'blurb' => 'Isolation, PageRank, Hub-Seiten: wo Linkjuice versickert und was zu tief liegt.',
            'prompts' => [
                'Welche wichtigen Seiten sind zu tief vergraben oder fast isoliert (Isolation-Level, wenige eingehende interne Links)? Schlage Verlinkungen von starken Seiten vor.',
                'Zeig mir Linkjuice-Verschwendung: Seiten mit hohem PageRank, die auf 404, Weiterleitungen oder unwichtige URLs verlinken.',
                'Baue aus den Link-Daten eine Hub-Struktur: welche Kategorien und Bereiche sind stark und welche schwach angebunden?',
                'Welche indexierbaren HTML-Seiten haben die wenigsten eingehenden internen Links, obwohl sie im Crawl sind? Top 20 mit Level und PageRank.',
                'Ich will diese Woche nur drei interne Links setzen: Welche Ziel-URLs bringen am meisten (wichtig, aber unterverlinkt), und von welchen starken Seiten aus sollte ich verlinken?',
            ],
        ],
        [
            'id' => 'content',
            'title' => 'Inhalt und Duplikate',
            'blurb' => 'Duplicate Content, Canonical-Gruppen, dünne Seiten, Meta-Daten, inkl. Cache, wenn du Text wirklich lesen willst.',
            'prompts' => [
                'Liste alle Duplicate-Content-Gruppen und Canonical-Gruppen auf, erkläre pro Gruppe, welche URL die Leader-Seite sein sollte und warum.',
                'Finde die dünnsten HTML-Seiten (wenig Text). Hole für die zehn schwächsten den Text aus dem Cache und schlage vor, was fehlt.',
                'Finde Title-, Description- und H1-Duplikate oder fehlende Meta-Daten über alle Seiten und schreibe Verbesserungsvorschläge.',
                'Vergleiche Title und H1 auf den wichtigsten Landingpages: wo widersprechen sie sich oder sind zu generisch?',
                'Gib mir die zehn doppelten oder fehlenden Titles, die ich heute noch im CMS ändern kann: fertige Alternativ-Titles, keine Theorie.',
            ],
        ],
        [
            'id' => 'clusters',
            'title' => 'Cluster als Auswertungsebene',
            'blurb' => 'Cluster sind deine Segmente. Seitentypen über Host/Path (oder HTML/DOM); technische Segmente möglichst über Audisto-Hints (Hint Equals „…“, auch kombiniert) – Katalog: https://audisto.com/hints/. Word-/Char-Count nur, wenn du bewusst Längen-Buckets willst.',
            'prompts' => [
                'Entwirf Cluster für meine typischen Seitentypen (Start, Kategorie, Produkt, Blog, …), werte sie nach dem Crawl aus und vergleiche Ladezeit, Hints und PageRank pro Cluster.',
                'Zeig mir, welche Seitentypen am stärksten von Hints betroffen sind und wo sich Fixes am meisten lohnen.',
                'Schlag technische Cluster vor, die echte Audisto-Hints nutzen (Hint Equals „…“, bei Bedarf mehrere mit AND/OR kombinieren). Basis: Hint-Inventory dieses Crawls und https://audisto.com/hints/. Keine Word-/Char-Count-Buckets als Ersatz für Hints.',
                'Schlage Audisto Scripting Language für Wortzahl-Buckets vor (z. B. Text Word Count 100-199, 200-299, …) plus Host- und MIME-Filter – nur als Längen-Segmente, fertig zum Einfügen.',
                'Welche meiner bestehenden Cluster sind am auffälligsten (Hints, Status, Response Time)? Kurzer Management-Summary.',
                'Ich filtere in Audisto oft stundenlang per Hand nach Seitentyp. Schlag mir 5-8 Cluster vor, die ich einmal einfüge und dann immer wieder für Status, Hints und Verlinkung nutzen kann.',
            ],
        ],
        [
            'id' => 'monitor',
            'title' => 'Monitoring und Veränderungen',
            'blurb' => 'Mehrere Crawls vergleichen: Relaunch, Deployment, schleichende Regressionen.',
            'prompts' => [
                'Vergleiche die letzten fünf Crawls: Was ist neu hinzugekommen, was verschwunden, wo hat sich Status, Canonical oder Content Size verändert?',
                'Hat sich nach dem letzten Deployment etwas verschlechtert (Statuscodes, Antwortzeiten, Indexierbarkeit)? Wenn ja, wo zuerst nachschauen?',
                'Richte ein Regelwerk ein, was bei jedem Crawl auffallen soll, und fasse den aktuellen Crawl als kurzen Bericht zusammen.',
                'Welche Hints sind seit dem vorletzten Crawl neu dazugekommen oder stark gestiegen?',
                'Schreib mir in fünf Bullet Points, was ich dem Team zum letzten Crawl sagen soll, ohne dass ich selbst die Audisto-Oberfläche durchklicke.',
            ],
        ],
        [
            'id' => 'compare',
            'requires' => 'crawl_diff_enabled',
            'title' => 'Zwei Crawls gegenüberstellen',
            'blurb' => 'Praxisfragen nach Relaunch, Deploy oder neuem Crawl: interne URL-Menge, neue 404er, geänderte Titles/Canonicals. Der Assistent nutzt den serverseitigen Vergleich (mit Host-/Segment-Filter), statt riesige Listen im Chat zu diffen.',
            'prompts' => [
                'Kannst du bei Audisto die beiden letzten Crawls vergleichen: Gab es gleich viele interne URLs auf meiner Domain, und wie viele waren das?',
                'Was ist zwischen dem vorletzten und dem letzten Crawl neu dazugekommen oder verschwunden (nur die eigene Domain), bitte mit ein paar Beispiel-URLs?',
                'Sind seit dem letzten Crawl neue 404er auf der Website entstanden? Anzahl und die wichtigsten Beispiele, inkl. ob URLs wieder erreichbar wurden.',
                'Haben sich Title oder Canonical auf bestehenden Seiten zwischen den beiden letzten Crawls geändert? Kurz die auffälligsten Fälle.',
                'Vergleiche die beiden letzten Crawls nur für indexierbare, erfolgreich gecrawlte Seiten meiner Domain: gleiche Anzahl? Was fehlt nur in einem der beiden?',
            ],
        ],
        [
            'id' => 'intl',
            'title' => 'International und Performance',
            'blurb' => 'Hreflang, Sprache, Core Web Vitals / Rendering, sofern der Crawl das erhoben hat.',
            'prompts' => [
                'Prüfe die Hreflang-Gruppen auf fehlende Rückverweise, falsche Sprachcodes und nicht erreichbare Ziele.',
                'Welche Seiten haben die schlechtesten Core-Web-Vitals-Werte (LCP, CLS, TBT), und was haben diese Seiten gemeinsam?',
                'Gibt es Seiten mit Language-/Charset-Hinweisen, die auf fehlerhafte Internationalisierung hindeuten?',
                'Fasse die Hreflang-Lage für DE/EN in drei Sätzen zusammen: Was ist kaputt, was ist ok, was muss ich als Nächstes fixen?',
                'Welche Templates oder URL-Muster erklären die schlechten Ladezeiten, ohne dass ich hunderte URLs einzeln öffne?',
            ],
        ],
        [
            'id' => 'monitoring',
            'title' => 'Monitoring (Checks & Alerts)',
            'blurb' => 'Wenn du Audisto Monitoring gebucht hast: Checks, Requirements und ausgelöste Alerts zum Crawl auswerten. Noch kein Monitoring? Über {link} kannst du es buchen oder upgraden.',
            'affiliate' => 'monitoring',
            'affiliate_label' => 'Audisto Monitoring',
            'prompts' => [
                'Schau dir die Monitoring-Checks des letzten Crawls an: Welche sind fehlgeschlagen, welche davon kritisch, und wie viele URLs sind betroffen?',
                'Gab es ausgelöste Alerts beim letzten Crawl? Wann, welcher Check, und wie viele Seiten sind durchgefallen?',
                'Welche Requirements scheitern am häufigsten? Nenn mir die Top-Checks und je ein paar Beispiel-URLs aus dem Crawl.',
                'Schreib mir einen kurzen Monitoring-Status fürs Team: Ampel (grün/gelb/rot), Top-3 Probleme, was heute zuerst dran ist.',
                'Priorisiere die fehlgeschlagenen Checks: Was kostet mich SEO-technisch am meisten, und was kann ich noch heute im CMS oder Code fixen?',
                'Entwirf Monitoring-Checks (CHECK … REQUIREMENT …) für meine wichtigsten Seitentypen. Requirements sollen vor allem relevante Audisto-Hints und HTTP/SEO-Fakten nutzen (Hint Equals „…“), nicht Word-/Char-Count oder fragile HTML-Contains-Strings. Nutze Hint-Inventory und https://audisto.com/hints/.',
            ],
        ],
        [
            'id' => 'combo',
            'title' => 'Kombination mit anderen Tools',
            'blurb' => 'Wenn dein Client noch weitere MCPs hat (z. B. Termlabs, Screaming Frog, Docs): Audisto liefert die Prioritäten, andere Tools die Vertiefung.',
            'prompts' => [
                'Nimm die zehn Seiten mit dem schwächsten Text aus Audisto, hole je einen Questionfinder- und TF-IDF-Auftrag (falls Termlabs verbunden ist) und liefere fertig optimierte Textentwürfe.',
                'Gleiche die Audisto-Daten mit einem Screaming-Frog-Export ab (falls vorhanden) und zeig mir die Abweichungen bei Status, Canonical und Title.',
                'Erstelle aus den Audisto-Findings eine priorisierte Ticket-Liste für Jira/Linear: Titel, warum, Beispiel-URL, geschätzter Impact.',
                'Formuliere aus den Top-Findings eine kurze E-Mail an die Entwickler: Was kaputt ist, warum es SEO kostet, und welche URLs sie zuerst anfassen sollen.',
                'Ich habe nur 30 Minuten: Nimm Audisto, priorisiere die drei wichtigsten Baustellen und sag mir genau, was ich als Nächstes im CMS oder Code ändern soll.',
            ],
        ],
    ],

    'limits_title' => 'Wichtige Grenzen (ehrlich)',
    'limits' => [
        ['Crawl-Einstellungen entscheiden', 'Ressourcen crawlen, JS-Rendering, URL-Limit (z. B. 10 000), Host-Scope: was nicht im Crawl ist, kann der MCP nicht erfinden.'],
        ['Ankertexte', 'Analysen zu Ankertexten gehen nur, wenn link_texts in den Crawl-Einstellungen aktiv ist. Sonst sagt der Assistent das, oder er liefert nur Link-Ziele.'],
        ['Textlänge', 'Exakte Wort-/Zeichenlänge pro URL ist keine Standard-Spalte. Nutze Cluster mit Text Word Count / Char Count oder stichprobenartig den Page Cache.'],
        ['Lange Requests', 'Große Listen und Aggregates können mehrere Minuten dauern. Lieber filtern (Host, Cluster, Hint) statt „alles auf einmal“.'],
        ['Nur lesend', 'Der MCP ändert keine Crawl-Einstellungen und legt keine Cluster in Audisto an. Er schlägt Audisto Scripting Language vor, du fügst sie im Frontend ein.'],
        ['Aussagekraft ≠ Magie', 'Schlechte oder unvollständige Crawls → schwache Analysen. Frag ruhig: „Reicht dieser Crawl für die Frage, oder sollten wir Einstellungen anpassen?“'],
    ],

    'power_title' => 'Prompts, die besonders gut funktionieren',
    'power_blurb' => 'Bausteine, die du an fast jede Frage anhängen kannst:',
    'power_tips' => [
        '„Beziehe dich auf den neuesten abgeschlossenen Crawl.“',
        '„Nur Host www.example.com und MIME text/html.“',
        '„Gruppiere nach Hint bzw. Seitentyp, max. 5 Beispiel-URLs pro Gruppe.“',
        '„Für Cluster/Checks: Hints bevorzugen (Hint Equals …, auch kombiniert); Word-/Char-Count nur wenn ich Längen will.“',
        '„Am Ende: 3 konkrete nächste Schritte für mich.“',
        '„Antwort als Audisto Scripting Language (CLUSTER … IS: … / CHECK …).“',
        '„Wenn Daten fehlen, sag klar was fehlt statt zu raten.“',
    ],

    'outro' => 'Du brauchst keine perfekte Frage. Fang klein an („aktueller Crawl?“, „404?“), dann steigern. Die besten Analysen entstehen oft im zweiten und dritten Follow-up.',
];
