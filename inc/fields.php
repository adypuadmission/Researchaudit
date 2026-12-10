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
            'group' => 'pub', 'code' => 'JOUR',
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
            'group' => 'pub', 'code' => 'CONF',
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
            'group' => 'pub', 'code' => 'BOOK',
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
            'group' => 'pub', 'code' => 'CHAP',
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
            'label' => 'Patent', 'icon' => '💡', 'group' => 'ipr', 'code' => 'PAT',
            'map' => ['title' => 'title', 'date' => 'filed', 'indexing' => 'status', 'doi' => 'application_no', 'venue' => 'office', 'authors' => 'inventors', 'amount' => 'revenue'],
            'fields' => [
                'title'          => ['Title of the Invention', 'text', true, null, 'Exact title as filed or granted'],
                'inventors'      => ['Inventor(s)', 'text', true, null, 'All inventors in order of application'],
                'applicants'     => ['Applicant(s) / Patentee', 'text', true, null, 'e.g. Ajeenkya D Y Patil University, Pune'],
                'department'     => ['Department / School', 'text', true, null, 'Department of the inventor'],
                'institution'    => ['Affiliated Institution', 'text', true, null, 'e.g. Ajeenkya DY Patil University, Pune'],
                'jurisdiction'   => ['Jurisdiction', 'select', true, ['Indian', 'Foreign', 'PCT (International)'], ''],
                'spec_type'      => ['Specification Filed', 'select', true, ['Provisional', 'Complete', 'PCT', 'Design'], ''],
                'patent_type'    => ['Type of Patent', 'select', true, ['Design', 'Utility', 'Process', 'Product', 'Copyright-based'], ''],
                'application_no' => ['Patent Application Number', 'text', true, null, 'Official number from the Patent Office'],
                'filed'          => ['Date of Filing', 'date', true, null, ''],
                'published'      => ['Date of Publication', 'date', false, null, ''],
                'journal_issue'  => ['Patent Office Journal Issue No.', 'text', false, null, 'e.g. 45/2026'],
                'exam_date'      => ['Request for Examination Date', 'date', false, null, ''],
                'fer_date'       => ['First Examination Report (FER) Date', 'date', false, null, ''],
                'grant_date'     => ['Date of Grant', 'date', false, null, ''],
                'patent_no'      => ['Granted Patent Number', 'text', false, null, 'If granted'],
                'status'         => ['Status of Patent', 'select', true, ['Filed', 'Published', 'Examination requested', 'FER issued', 'FER replied', 'Granted', 'Refused', 'Abandoned', 'Commercialized'], ''],
                'country'        => ['Country of Filing', 'text', true, null, 'e.g. India / USA / PCT'],
                'office'         => ['Patent Office / Authority', 'text', true, null, 'e.g. Indian Patent Office (Mumbai), USPTO, WIPO'],
                'ipc'            => ['Patent Classification / IPC Code', 'text', false, null, 'e.g. G06F 17/30'],
                'field'          => ['Field of Invention', 'text', true, null, 'e.g. Mechanical Engineering, Biotechnology'],
                'ownership'      => ['Ownership', 'select', true, ['University (ADYPU)', 'Inventor(s)', 'Joint – University & Inventor(s)', 'Joint – Industry partner'], ''],
                'fees_by'        => ['Filing Fees Paid By', 'select', false, ['University', 'Self', 'Funding agency', 'Industry partner'], ''],
                'commercialized' => ['Commercialisation', 'select', false, ['No', 'Licensed', 'Commercialised', 'Technology transferred'], ''],
                'licensee'       => ['Licensee / Industry Partner', 'text', false, null, 'If licensed or transferred'],
                'revenue'        => ['Licensing Revenue (₹)', 'number', false, null, '0'],
                'category'       => ['Category (for IQAC)', 'select', true, ['Faculty Patent', 'Student Patent', 'Collaborative Patent'], ''],
                'collaborators'  => ['Collaborating Organization / Institute (if any)', 'text', false, null, 'Partner institution or industry'],
            ],
        ],
        'copyright' => [
            'label' => 'Copyright', 'icon' => '©️', 'group' => 'ipr', 'code' => 'COPY',
            'map' => ['title' => 'title', 'date' => 'applied', 'indexing' => 'status', 'doi' => 'diary_no', 'venue' => 'country', 'authors' => 'authors', 'amount' => 'revenue'],
            'fields' => [
                'title'          => ['Title of the Work', 'text', true, null, 'Exact title as registered'],
                'authors'        => ['Author(s) of the Work', 'text', true, null, 'All authors in order'],
                'applicants'     => ['Applicant(s) / Copyright Owner', 'text', true, null, 'e.g. Ajeenkya D Y Patil University, Pune'],
                'department'     => ['Department / School', 'text', true, null, 'Department the author(s) belong to'],
                'class_of_work'  => ['Class of Work (Copyright Office)', 'select', true, ['Literary / Dramatic', 'Musical', 'Artistic', 'Cinematograph Film', 'Sound Recording', 'Computer Software'], ''],
                'work_type'      => ['Type of Work', 'select', true, ['Literary', 'Artistic', 'Software', 'Musical', 'Design', 'Educational Content', 'Digital Media', 'Training Module', 'Manual', 'Other'], ''],
                'language'       => ['Language of the Work', 'text', false, null, 'e.g. English / Marathi / Python'],
                'pub_state'      => ['Published / Unpublished', 'select', true, ['Published', 'Unpublished'], ''],
                'first_pub_year' => ['Year of First Publication', 'text', false, null, 'If published'],
                'diary_no'       => ['Diary Number', 'text', true, null, 'e.g. 12345/2026-CO/SW'],
                'applied'        => ['Date of Application (Filing Date)', 'date', true, null, ''],
                'status'         => ['Status', 'select', true, ['Filed', 'Under examination (30-day waiting)', 'Discrepancy letter issued', 'Registered', 'Granted', 'Rejected'], ''],
                'reg_no'         => ['Registration (ROC) Number', 'text', false, null, 'e.g. SW-12345/2026 — after registration'],
                'registered'     => ['Date of Registration (Grant Date)', 'date', false, null, ''],
                'country'        => ['Country / Copyright Office', 'text', true, null, 'e.g. Copyright Office, New Delhi'],
                'field'          => ['Field / Domain', 'text', true, null, ''],
                'ownership'      => ['Ownership', 'select', true, ['University (ADYPU)', 'Author(s)', 'Joint – University & Author(s)', 'Joint – Industry partner'], ''],
                'fees_by'        => ['Filing Fees Paid By', 'select', false, ['University', 'Self', 'Funding agency', 'Industry partner'], ''],
                'commercialized' => ['Commercialisation', 'select', false, ['No', 'Licensed', 'Sold / Commercialised'], ''],
                'revenue'        => ['Revenue Earned (₹)', 'number', false, null, '0'],
                'link'           => ['Link to Certificate / e-Register', 'text', false, null, 'https://…'],
                'category'       => ['Category (for IQAC use)', 'select', true, ['Faculty', 'Student', 'Collaborative', 'Institutional'], ''],
                'collaborators'  => ['Collaborating Organization / Co-author (if any)', 'text', false, null, ''],
            ],
        ],
        'design' => [
            'label' => 'Design Registration', 'icon' => '📐', 'group' => 'ipr', 'code' => 'DES',
            'map' => ['title' => 'title', 'date' => 'filed', 'indexing' => 'status', 'doi' => 'design_no', 'venue' => 'office', 'authors' => 'creators'],
            'fields' => [
                'title'      => ['Title of the Design / Article', 'text', true, null, 'As filed under the Designs Act'],
                'creators'   => ['Creator(s) / Proprietor(s)', 'text', true, null, ''],
                'design_no'  => ['Design Application Number', 'text', true, null, ''],
                'loc_class'  => ['Locarno Class', 'text', true, null, 'e.g. 14-02'],
                'filed'      => ['Date of Filing', 'date', true, null, ''],
                'status'     => ['Status', 'select', true, ['Filed', 'Under examination', 'Registered', 'Refused'], ''],
                'registered' => ['Date of Registration', 'date', false, null, ''],
                'journal_no' => ['Patent Office Journal No.', 'text', false, null, ''],
                'office'     => ['Office', 'text', true, null, 'e.g. Patent Office, Kolkata'],
                'category'   => ['Category (for IQAC)', 'select', true, ['Faculty', 'Student', 'Collaborative'], ''],
            ],
        ],
        'project' => [
            'label' => 'Funded Research Project', 'icon' => '💰', 'group' => 'fund', 'code' => 'PROJ',
            'map' => ['title' => 'title', 'date' => 'sanction_date', 'indexing' => 'agency_type', 'doi' => 'sanction_no', 'venue' => 'agency', 'authors' => 'pi', 'amount' => 'amount_sanctioned', 'received' => 'amount_received'],
            'fields' => [
                'title'             => ['Title of the Project', 'text', true, null, ''],
                'pi'                => ['Principal Investigator (PI)', 'text', true, null, ''],
                'copi'              => ['Co-Principal Investigator(s)', 'text', false, null, ''],
                'role'              => ['Your Role', 'select', true, ['PI', 'Co-PI'], ''],
                'agency'            => ['Funding Agency', 'text', true, null, 'e.g. DST-SERB, AICTE, ICSSR, DBT, Industry name'],
                'agency_type'       => ['Type of Funding Agency', 'select', true, ['Government – Central', 'Government – State', 'Non-Government / Industry', 'International', 'Institutional Seed Money'], ''],
                'scheme'            => ['Scheme / Call', 'text', false, null, 'e.g. SERB-CRG, AICTE-RPS'],
                'sanction_no'       => ['Sanction Order Number', 'text', true, null, ''],
                'sanction_date'     => ['Date of Sanction', 'date', true, null, ''],
                'duration'          => ['Duration (months)', 'number', true, null, '24'],
                'amount_sanctioned' => ['Amount Sanctioned (₹)', 'number', true, null, ''],
                'amount_received'   => ['Amount Received so far (₹)', 'number', false, null, ''],
                'status'            => ['Project Status', 'select', true, ['Sanctioned', 'Ongoing', 'Completed', 'Closed (UC submitted)'], ''],
                'outcomes'          => ['Outcomes (papers, patents, products)', 'textarea', false, null, ''],
            ],
        ],
        'consultancy' => [
            'label' => 'Consultancy Project', 'icon' => '🤝', 'group' => 'fund', 'code' => 'CONS',
            'map' => ['title' => 'title', 'date' => 'start', 'indexing' => 'client_type', 'doi' => 'agreement_no', 'venue' => 'client', 'authors' => 'consultants', 'amount' => 'amount', 'received' => 'received'],
            'fields' => [
                'title'        => ['Title of the Consultancy Project', 'text', true, null, ''],
                'consultants'  => ['Name(s) of Consultant(s)', 'text', true, null, ''],
                'client'       => ['Client / Sponsoring Organisation (with contact)', 'text', true, null, ''],
                'client_type'  => ['Client Type', 'select', true, ['Industry', 'Government', 'NGO', 'Academic Institution', 'International'], ''],
                'agreement_no' => ['Agreement / Work Order / Invoice No.', 'text', true, null, ''],
                'start'        => ['Start Date', 'date', true, null, ''],
                'end'          => ['End Date', 'date', false, null, ''],
                'amount'       => ['Revenue Generated (₹)', 'number', true, null, ''],
                'received'     => ['Amount Received so far (₹)', 'number', false, null, ''],
                'status'       => ['Status', 'select', true, ['Ongoing', 'Completed'], ''],
                'deliverables' => ['Scope / Deliverables', 'textarea', false, null, ''],
            ],
        ],
        'training' => [
            'label' => 'Corporate Training / EDP', 'icon' => '🎯', 'group' => 'fund', 'code' => 'TRG',
            'map' => ['title' => 'title', 'date' => 'from', 'indexing' => 'category', 'doi' => 'order_no', 'venue' => 'client', 'authors' => 'trainers', 'amount' => 'amount'],
            'fields' => [
                'title'        => ['Title of the Programme', 'text', true, null, ''],
                'trainers'     => ['Trainer(s) / Resource Person(s)', 'text', true, null, ''],
                'client'       => ['Organisation Trained', 'text', true, null, ''],
                'category'     => ['Programme Type', 'select', true, ['Corporate Training', 'Executive Development Programme (EDP)', 'Management Development Programme (MDP)', 'Faculty Training (external)'], ''],
                'participants' => ['Number of Participants', 'number', true, null, ''],
                'from'         => ['From', 'date', true, null, ''],
                'to'           => ['To', 'date', true, null, ''],
                'mode'         => ['Mode', 'select', true, ['Onsite', 'Online', 'Hybrid'], ''],
                'order_no'     => ['Work Order / Invoice No.', 'text', false, null, ''],
                'amount'       => ['Revenue Generated (₹)', 'number', true, null, ''],
            ],
        ],
        'phd' => [
            'label' => 'Ph.D. Guidance', 'icon' => '🎓', 'group' => 'profile', 'code' => 'PHD',
            'map' => ['title' => 'title', 'date' => 'reg_date', 'indexing' => 'status', 'doi' => 'reg_no', 'venue' => 'university', 'authors' => 'scholar'],
            'fields' => [
                'scholar'    => ['Name of the Ph.D. Scholar', 'text', true, null, ''],
                'title'      => ['Title of the Thesis', 'text', true, null, ''],
                'reg_no'     => ['Scholar Registration No. (PRN)', 'text', true, null, ''],
                'university' => ['Awarding University', 'text', true, null, 'e.g. Ajeenkya D Y Patil University'],
                'role'       => ['Your Role', 'select', true, ['Supervisor / Guide', 'Co-supervisor / Co-guide'], ''],
                'status'     => ['Status', 'select', true, ['Registered (ongoing)', 'Pre-synopsis done', 'Thesis submitted', 'Awarded'], ''],
                'reg_date'   => ['Date of Registration', 'date', true, null, ''],
                'award_date' => ['Date of Award (notification)', 'date', false, null, ''],
                'fellowship' => ['Fellowship (if any)', 'text', false, null, 'e.g. UGC-JRF, CSIR, institutional'],
            ],
        ],
        'award' => [
            'label' => 'Award / Recognition', 'icon' => '🏆', 'group' => 'profile', 'code' => 'AWD',
            'map' => ['title' => 'title', 'date' => 'date', 'indexing' => 'level', 'doi' => 'link', 'venue' => 'body', 'authors' => 'awardee', 'amount' => 'amount'],
            'fields' => [
                'title'   => ['Name of the Award / Recognition', 'text', true, null, ''],
                'awardee' => ['Name of Awardee(s)', 'text', true, null, ''],
                'body'    => ['Conferring Body / Agency', 'text', true, null, ''],
                'type'    => ['Type', 'select', true, ['Research Award', 'Best Paper Award', 'Fellowship', 'Recognition as Research Guide', 'Innovation / Patent Award', 'Teaching Award', 'Other'], ''],
                'level'   => ['Level', 'select', true, ['International', 'National', 'State', 'University'], ''],
                'date'    => ['Date of Award', 'date', true, null, ''],
                'amount'  => ['Cash Prize / Grant (₹)', 'number', false, null, ''],
                'link'    => ['Link (announcement / certificate)', 'text', false, null, ''],
            ],
        ],
        'talk' => [
            'label' => 'Invited Talk / Keynote', 'icon' => '🎙️', 'group' => 'profile', 'code' => 'TALK',
            'map' => ['title' => 'title', 'date' => 'date', 'indexing' => 'level', 'doi' => 'link', 'venue' => 'event', 'authors' => 'speaker'],
            'fields' => [
                'title'     => ['Topic of the Talk', 'text', true, null, ''],
                'speaker'   => ['Speaker', 'text', true, null, ''],
                'role'      => ['Role', 'select', true, ['Keynote Speaker', 'Invited Speaker', 'Resource Person', 'Session Chair', 'Panelist', 'Jury / Judge'], ''],
                'event'     => ['Name of the Event', 'text', true, null, ''],
                'organizer' => ['Organising Institution', 'text', true, null, ''],
                'level'     => ['Level', 'select', true, ['International', 'National', 'State', 'Institutional'], ''],
                'date'      => ['Date', 'date', true, null, ''],
                'mode'      => ['Mode', 'select', true, ['Offline', 'Online'], ''],
                'link'      => ['Link (brochure / recording)', 'text', false, null, ''],
            ],
        ],
        'editorial' => [
            'label' => 'Editorial / Reviewer Role', 'icon' => '📝', 'group' => 'profile', 'code' => 'EDT',
            'map' => ['title' => 'journal', 'date' => 'from', 'indexing' => 'indexing', 'doi' => 'link', 'venue' => 'publisher', 'authors' => 'member'],
            'fields' => [
                'journal'   => ['Journal / Conference / Book Series', 'text', true, null, ''],
                'member'    => ['Name of Faculty', 'text', true, null, ''],
                'role'      => ['Role', 'select', true, ['Editor-in-Chief', 'Associate Editor', 'Editorial Board Member', 'Guest Editor (special issue)', 'Reviewer', 'TPC Member'], ''],
                'publisher' => ['Publisher', 'text', true, null, 'e.g. Elsevier, Springer, IEEE'],
                'indexing'  => ['Indexing', 'select', true, ['Scopus', 'Web of Science', 'UGC CARE', 'Other'], ''],
                'from'      => ['Since', 'date', true, null, ''],
                'to'        => ['Till (leave blank if ongoing)', 'date', false, null, ''],
                'reviews'   => ['Manuscripts Reviewed (this year)', 'number', false, null, ''],
                'link'      => ['Link to Editorial Board / Reviewer Certificate', 'text', false, null, ''],
            ],
        ],
        'event' => [
            'label' => 'Conference / Workshop Organised', 'icon' => '🏛️', 'group' => 'collab', 'code' => 'EVT',
            'map' => ['title' => 'title', 'date' => 'from', 'indexing' => 'theme', 'doi' => 'link', 'venue' => 'event_type', 'authors' => 'organisers', 'amount' => 'sponsor_amount'],
            'fields' => [
                'title'          => ['Title of the Event', 'text', true, null, ''],
                'event_type'     => ['Event Type', 'select', true, ['International Conference', 'National Conference', 'Workshop', 'Seminar / Webinar', 'FDP', 'STTP', 'Hackathon'], ''],
                'theme'          => ['Theme (NAAC 3.2.2)', 'select', true, ['Research Methodology', 'IPR', 'Entrepreneurship', 'Industry–Academia', 'Domain / Technical'], ''],
                'organisers'     => ['Convener / Coordinator(s)', 'text', true, null, ''],
                'role'           => ['Your Role', 'select', true, ['Convener', 'Coordinator', 'Organising Secretary', 'Committee Member'], ''],
                'from'           => ['From', 'date', true, null, ''],
                'to'             => ['To', 'date', true, null, ''],
                'participants'   => ['Number of Participants', 'number', true, null, ''],
                'sponsor'        => ['Sponsoring Agency', 'text', false, null, 'e.g. AICTE-ATAL, IEEE, Industry'],
                'sponsor_amount' => ['Sponsorship Received (₹)', 'number', false, null, ''],
                'link'           => ['Link (brochure / report)', 'text', false, null, ''],
            ],
        ],
        'mou' => [
            'label' => 'Collaboration / MoU', 'icon' => '🔗', 'group' => 'collab', 'code' => 'MOU',
            'map' => ['title' => 'title', 'date' => 'signed', 'indexing' => 'activity', 'doi' => 'link', 'venue' => 'partner', 'authors' => 'coordinator', 'amount' => 'funding'],
            'fields' => [
                'title'        => ['Title / Purpose of Collaboration', 'text', true, null, ''],
                'partner'      => ['Partner Organisation', 'text', true, null, ''],
                'partner_type' => ['Partner Type', 'select', true, ['Industry', 'University – India', 'University – Abroad', 'Research Lab / Institute', 'Government', 'NGO'], ''],
                'activity'     => ['Nature of Activity', 'select', true, ['MoU', 'Joint Research', 'Faculty Exchange', 'Student Exchange', 'Internship / On-the-job training', 'Shared Facility'], ''],
                'coordinator'  => ['Faculty Coordinator', 'text', true, null, ''],
                'signed'       => ['Date of Signing / Start', 'date', true, null, ''],
                'valid_till'   => ['Valid Till', 'date', false, null, ''],
                'funding'      => ['Financial Support (₹, if any)', 'number', false, null, ''],
                'outcomes'     => ['Activities / Outcomes', 'textarea', false, null, ''],
                'link'         => ['Link to MoU copy', 'text', false, null, ''],
            ],
        ],
        'startup' => [
            'label' => 'Startup / Tech Transfer', 'icon' => '🚀', 'group' => 'collab', 'code' => 'STUP',
            'map' => ['title' => 'title', 'date' => 'date', 'indexing' => 'stage', 'doi' => 'reg_no', 'venue' => 'incubator', 'authors' => 'founders', 'amount' => 'funding'],
            'fields' => [
                'title'     => ['Startup / Technology Name', 'text', true, null, ''],
                'founders'  => ['Founders / Team', 'text', true, null, ''],
                'stage'     => ['Stage', 'select', true, ['Idea / Prototype', 'Incubated', 'Registered Company', 'Funded', 'Technology Transferred', 'Product Commercialised'], ''],
                'reg_no'    => ['CIN / DPIIT Recognition No.', 'text', false, null, ''],
                'incubator' => ['Incubator / Partner', 'text', true, null, 'e.g. ADYPU Incubation Centre'],
                'date'      => ['Date (incorporation / transfer)', 'date', true, null, ''],
                'funding'   => ['Funding Raised (₹)', 'number', false, null, ''],
                'revenue'   => ['Revenue (₹, last FY)', 'number', false, null, ''],
                'link'      => ['Website / Link', 'text', false, null, ''],
            ],
        ],
    ];
}

const TYPE_GROUPS = [
    'pub'     => ['Publications', '📚'],
    'ipr'     => ['Patents & IPR', '💡'],
    'fund'    => ['Funding & Consultancy', '💰'],
    'profile' => ['Research Profile', '🎓'],
    'collab'  => ['Extension & Collaboration', '🔗'],
];
function types_in(string $group): array { return array_keys(array_filter(pub_types(), fn($t) => ($t['group'] ?? 'pub') === $group)); }
function is_pub(string $k): bool { return (pub_types()[$k]['group'] ?? '') === 'pub'; }
function inr($n): string
{
    $n = (float)$n; if ($n <= 0) return '₹0';
    if ($n >= 1e7) return '₹' . rtrim(rtrim(number_format($n / 1e7, 2), '0'), '.') . ' Cr';
    if ($n >= 1e5) return '₹' . rtrim(rtrim(number_format($n / 1e5, 2), '0'), '.') . ' L';
    return '₹' . number_format($n);
}
/* Maps a record's own fields onto the common columns every report uses. */
function build_row(string $ptype, array $vals): array
{
    $map = pub_type($ptype)['map'];
    $g = fn($k) => isset($map[$k]) ? (string)($vals[$map[$k]] ?? '') : '';
    return ['title' => $g('title'), 'venue' => $g('venue'), 'authors' => $g('authors'), 'pub_date' => $g('date'), 'indexing' => $g('indexing'),
            'quartile' => $g('quartile'), 'doi' => $g('doi'), 'amount' => (float)($g('amount') ?: 0), 'amount_recv' => (float)($g('received') ?: 0)];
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
