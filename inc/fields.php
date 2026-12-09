<?php
/* Publication types and their fields — mirrors the IQAC format of the original add.php.
   Each field: [label, input, required, options|null, placeholder]
   'map' tells the system which field holds the title / date / indexing / doi / authors / quartile. */

const SDGS = [
    1 => 'No Poverty', 2 => 'Zero Hunger', 3 => 'Good Health and Well-being', 4 => 'Quality Education',
    5 => 'Gender Equality', 6 => 'Clean Water and Sanitation', 7 => 'Affordable and Clean Energy',
    8 => 'Decent Work and Economic Growth', 9 => 'Industry, Innovation and Infrastructure',
    10 => 'Reduced Inequalities', 11 => 'Sustainable Cities and Communities',
    12 => 'Responsible Consumption and Production', 13 => 'Climate Action', 14 => 'Life Below Water',
    15 => 'Life on Land', 16 => 'Peace, Justice and Strong Institutions', 17 => 'Partnerships for the Goals',
];

function pub_types(): array
{
    return [
        'journal' => [
            'label' => 'Journal Paper', 'icon' => '📰',
            'map' => ['title' => 'title', 'date' => 'published', 'indexing' => 'indexing', 'doi' => 'doi', 'venue' => 'journal', 'quartile' => 'quartile', 'authors' => 'authors'],
            'fields' => [
                'title'     => ['Title of the Paper', 'text', true, null, 'Full title as published'],
                'authors'   => ['Authors (in order)', 'text', true, null, 'All authors in order as published'],
                'journal'   => ['Name of Journal', 'text', true, null, 'Full name of the journal'],
                'quartile'  => ['Journal Quartile', 'select', true, ['Q1', 'Q2', 'Q3', 'Q4', 'Not ranked'], ''],
                'issn'      => ['ISSN Number', 'text', true, null, 'International Standard Serial Number'],
                'publisher' => ['Publisher', 'text', true, null, 'Name of publishing organisation'],
                'pages'     => ['Page Numbers', 'text', true, null, 'e.g. pp. 45–57'],
                'issue'     => ['Issue', 'text', true, null, 'e.g. Issue 2'],
                'volume'    => ['Volume', 'text', true, null, 'e.g. Vol. 10'],
                'published' => ['Month & Year of Publication', 'month', true, null, ''],
                'indexing'  => ['Indexing Database', 'select', true, ['Scopus', 'Web of Science', 'UGC CARE', 'Others'], ''],
                'impact'    => ['Impact Factor / Cite Score', 'text', false, null, 'Latest value, if available'],
                'doi'       => ['DOI / URL', 'text', true, null, 'Digital Object Identifier link'],
                'category'  => ['Category', 'select', true, ['International', 'National'], ''],
                'affiliation' => ['ADYPU affiliation printed on the paper?', 'select', true, ['Yes', 'No'], ''],
            ],
        ],
        'conf' => [
            'label' => 'Conference Paper', 'icon' => '🎤',
            'map' => ['title' => 'title', 'date' => 'published', 'indexing' => 'indexing', 'doi' => 'doi', 'venue' => 'conference', 'authors' => 'authors'],
            'fields' => [
                'title'       => ['Title of the Paper', 'text', true, null, 'Exact title as published or presented'],
                'authors'     => ['Author', 'text', true, null, 'All authors in order'],
                'institution' => ['Affiliated Institution', 'text', true, null, 'Full name of the university or institute'],
                'conference'  => ['Title of the Conference / Seminar', 'text', true, null, 'Full name of the conference'],
                'organizer'   => ['Organizer', 'text', true, null, 'Host institution, organisation or association'],
                'conf_type'   => ['Conference Type', 'select', true, ['International', 'National', 'Regional', 'State', 'Institutional'], ''],
                'venue'       => ['Venue / Location', 'text', true, null, 'City, Country (e.g. Pune, India)'],
                'dates_from'  => ['Conference From', 'date', true, null, ''],
                'dates_to'    => ['Conference To', 'date', true, null, ''],
                'proceedings' => ['Title of Proceedings (if published)', 'text', false, null, 'Proceedings or book of abstracts'],
                'isbn'        => ['ISBN / ISSN (if available)', 'text', false, null, ''],
                'publisher'   => ['Publisher / Publication Details', 'text', true, null, 'e.g. IEEE, Springer, Elsevier'],
                'published'   => ['Month & Year of Publication', 'month', true, null, ''],
                'pages'       => ['Page Numbers (if applicable)', 'text', false, null, 'e.g. pp. 145–152'],
                'indexing'    => ['Indexing', 'select', true, ['Scopus', 'Web of Science', 'UGC CARE', 'IEEE Xplore', 'Non-Indexed'], ''],
                'doi'         => ['DOI / URL', 'text', true, null, 'Digital Object Identifier or link'],
                'mode'        => ['Mode of Presentation', 'select', true, ['Oral', 'Poster', 'Virtual', 'Hybrid'], ''],
                'category'    => ['Category (for IQAC use)', 'select', true, ['Faculty', 'Student', 'Collaborative', 'Institutional'], ''],
            ],
        ],
        'book' => [
            'label' => 'Book', 'icon' => '📘',
            'map' => ['title' => 'title', 'date' => 'published', 'indexing' => 'indexing', 'doi' => 'doi', 'venue' => 'publisher', 'authors' => 'authors'],
            'fields' => [
                'title'          => ['Title of the Book', 'text', true, null, 'Full title as on the cover and title page'],
                'authors'        => ['Author / Editor', 'text', true, null, 'All authors or editors in order'],
                'contribution'   => ['Type of Contribution', 'select', true, ['Authored Book', 'Edited Book', 'Monograph', 'Textbook', 'Reference Book'], ''],
                'publisher'      => ['Publisher Name', 'text', true, null, 'e.g. Springer, Routledge, Sage'],
                'place'          => ['Place of Publication', 'text', true, null, 'City, Country (as per title page)'],
                'isbn'           => ['ISBN Number', 'text', true, null, 'e.g. ISBN 978-93-XXXX-XXXX-X'],
                'published'      => ['Month & Year of Publication', 'month', true, null, ''],
                'edition'        => ['Edition / Volume', 'text', false, null, 'First / Second Edition, or Vol. 1'],
                'total_pages'    => ['Total Pages', 'text', true, null, 'Total number of pages in the book'],
                'publisher_type' => ['Publisher Type', 'select', true, ['National', 'International'], ''],
                'indexing'       => ['Indexed In', 'select', true, ['Scopus', 'Web of Science', 'UGC CARE', 'Non-indexed'], ''],
                'doi'            => ['ISBN-Linked DOI / URL', 'text', false, null, 'DOI or direct URL, if available'],
                'funding'        => ['Funding / Sponsorship', 'text', false, null, 'Grant or support, if any'],
                'collaborators'  => ['Collaborating Institution / Co-authors (if any)', 'text', false, null, ''],
                'description'    => ['Brief Description / Theme', 'textarea', false, null, 'Two or three lines on the focus of the book'],
                'category'       => ['Category (for IQAC use)', 'select', true, ['Faculty Publication', 'Student Publication', 'Collaborative', 'Institutional'], ''],
            ],
        ],
        'chapter' => [
            'label' => 'Book Chapter', 'icon' => '📑',
            'map' => ['title' => 'chapter', 'date' => 'published', 'indexing' => 'indexing', 'doi' => 'doi', 'venue' => 'book', 'authors' => 'authors'],
            'fields' => [
                'book'      => ['Title of the Book', 'text', true, null, 'Full title as per the cover page'],
                'chapter'   => ['Title of the Chapter', 'text', true, null, 'Exact title of the contribution'],
                'authors'   => ['Author / Editor', 'text', true, null, 'All authors'],
                'publisher' => ['Publisher', 'text', true, null, 'Name of the publisher'],
                'isbn'      => ['ISBN Number', 'text', true, null, 'International Standard Book Number'],
                'edition'   => ['Edition / Volume', 'text', false, null, ''],
                'published' => ['Month & Year of Publication', 'month', true, null, ''],
                'pages'     => ['Page Numbers', 'text', true, null, 'e.g. pp. 102–118'],
                'place'     => ['Place of Publication', 'text', true, null, 'City, Country'],
                'pub_type'  => ['Type', 'select', true, ['National', 'International'], ''],
                'indexing'  => ['Indexed In (if applicable)', 'text', false, null, 'e.g. Scopus Indexed Book Series'],
                'doi'       => ['DOI / URL', 'text', false, null, ''],
            ],
        ],
        'patent' => [
            'label' => 'Patent', 'icon' => '💡',
            'map' => ['title' => 'title', 'date' => 'filed', 'indexing' => 'status', 'doi' => 'application_no', 'venue' => 'office', 'authors' => 'inventors'],
            'fields' => [
                'title'          => ['Title of the Patent', 'text', true, null, 'Exact title as filed or approved'],
                'inventors'      => ['Name of Inventor(s)', 'text', true, null, 'All inventors in order of application'],
                'department'     => ['Department / School', 'text', true, null, 'Department of the inventor'],
                'institution'    => ['Affiliated Institution', 'text', true, null, 'e.g. Ajeenkya DY Patil University, Pune'],
                'application_no' => ['Patent Application Number', 'text', true, null, 'Official number from the Patent Office'],
                'filed'          => ['Date of Filing', 'date', true, null, ''],
                'published'      => ['Date of Publication', 'date', false, null, ''],
                'patent_no'      => ['Patent Number', 'text', false, null, 'Granted patent number, if granted'],
                'status'         => ['Status of Patent', 'select', true, ['Filed', 'Published', 'Granted', 'Commercialized'], ''],
                'country'        => ['Country of Filing', 'text', true, null, 'e.g. India / USA / PCT'],
                'office'         => ['Patent Office / Authority', 'text', true, null, 'e.g. Indian Patent Office, USPTO, WIPO'],
                'patent_type'    => ['Type of Patent', 'select', true, ['Design', 'Utility', 'Process', 'Product', 'Copyright-based'], ''],
                'category'       => ['Category (for IQAC)', 'select', true, ['Faculty Patent', 'Student Patent', 'Collaborative Patent'], ''],
                'collaborators'  => ['Collaborating Organization / Institute (if any)', 'text', false, null, 'Partner institution or industry'],
                'field'          => ['Field of Invention', 'text', true, null, 'e.g. Mechanical Engineering, Biotechnology'],
                'ipc'            => ['Patent Classification / IPC Code', 'text', false, null, 'e.g. G06F 17/30'],
            ],
        ],
        'copyright' => [
            'label' => 'Copyright', 'icon' => '©️',
            'map' => ['title' => 'title', 'date' => 'applied', 'indexing' => 'status', 'doi' => 'reg_no', 'venue' => 'country', 'authors' => 'authors'],
            'fields' => [
                'title'         => ['Title of the Work', 'text', true, null, 'Exact title as registered'],
                'authors'       => ['Name of Author(s)', 'text', true, null, 'All authors in order'],
                'department'    => ['Department / School', 'text', true, null, 'Department the author(s) belong to'],
                'work_type'     => ['Type of Work', 'select', true, ['Literary', 'Artistic', 'Software', 'Musical', 'Design', 'Educational Content', 'Digital Media', 'Training Module', 'Manual', 'Other'], ''],
                'reg_no'        => ['Registration Number', 'text', false, null, 'Official number, after grant'],
                'applied'       => ['Date of Application (Filing Date)', 'date', true, null, ''],
                'registered'    => ['Date of Registration (Grant Date)', 'date', false, null, ''],
                'status'        => ['Status', 'select', true, ['Filed', 'Registered', 'Granted'], ''],
                'country'       => ['Country / Copyright Office', 'text', true, null, ''],
                'field'         => ['Field / Domain', 'text', true, null, ''],
                'category'      => ['Category (for IQAC use)', 'select', true, ['Faculty', 'Student', 'Collaborative', 'Institutional'], ''],
                'collaborators' => ['Collaborating Organization / Co-author (if any)', 'text', false, null, ''],
            ],
        ],
    ];
}

function pub_type(string $k): ?array { return pub_types()[$k] ?? null; }
function pub_label(string $k): string { return pub_types()[$k]['label'] ?? ucfirst($k); }

/* Academic year runs June → May */
function academic_years(int $count = 10): array
{
    $y = (int)date('Y'); if ((int)date('n') < 6) $y--;
    $out = [];
    for ($i = 0; $i < $count; $i++) { $a = $y - $i; $out[] = $a . '-' . substr((string)($a + 1), 2); }
    return $out;
}
function current_ay(): string { return academic_years(1)[0]; }
