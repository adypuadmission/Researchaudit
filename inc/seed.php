<?php
/* First-run seeding: schools + role accounts (+ optional demo submissions with realistic history). */

function seed_base(PDO $pdo): void
{
    global $CFG;
    $schools = [
        ['ENG', 'School of Engineering', 'Computer Science & Engineering, AI & Data Science, Cyber Security, Biotechnology, Biomedical Engineering, Mechanical Engineering, Robotics, Civil Engineering, First Year (Basic Sciences)'],
        ['MGT', 'School of Management', 'MBA, BBA, Business Analytics'],
        ['LAW', 'School of Law', 'Law'],
        ['DES', 'School of Design', 'Product Design, Communication Design, Fashion Design, Interior Design'],
        ['SCI', 'School of Science', 'Physics, Chemistry, Mathematics, Life Sciences'],
        ['ARC', 'School of Architecture', 'Architecture'],
        ['HOS', 'School of Hospitality', 'Hotel Management, Culinary Arts'],
        ['LA',  'School of Liberal Arts', 'Psychology, Economics, English, Political Science'],
        ['FM',  'School of Film & Media', 'Film Making, Journalism & Mass Communication, Animation'],
    ];
    foreach ($schools as [$c, $n, $d]) insert('schools', ['code' => $c, 'name' => $n, 'departments' => $d, 'active' => 1]);

    $pw = password_hash($CFG['seed_demo_data'] ? $CFG['demo_password'] : ($CFG['initial_password'] ?: $CFG['demo_password']), PASSWORD_DEFAULT);
    $dom = $CFG['account_domain'];
    $t = now();
    $mk = fn($name, $email, $role, $sid = null, $dept = null, $desig = null, $erp = null) =>
        insert('users', ['name' => $name, 'email' => $email, 'erp_id' => $erp, 'password_hash' => $pw, 'role' => $role, 'school_id' => $sid,
            'department' => $dept, 'designation' => $desig, 'active' => 1, 'created_at' => $t]);

    $mk($CFG['admin_email'] ? 'Associate Dean – Academics (Administrator)' : 'System Administrator', strtolower($CFG['admin_email'] ?: "admin@$dom"), 'admin', null, null, 'Administrator', 'ADM001');
    $mk('IQAC Coordinator', "iqac@$dom", 'iqac', null, 'IQAC', 'Director – IQAC', 'IQAC01');
    $mk('University Research Dean', "urd@$dom", 'urd', null, 'Research & Development', 'Dean – Research', 'URD01');
    foreach (all('SELECT * FROM schools') as $s) {
        $c = strtolower($s['code']);
        $mk("Research Head – {$s['code']}", "srh.$c@$dom", 'srh', $s['id'], null, 'School Research Coordinator', 'SRH' . $s['code']);
        $mk("Dean – {$s['name']}", "dean.$c@$dom", 'dean', $s['id'], null, 'Dean', 'DEAN' . $s['code']);
    }
    audit('SYSTEM_INITIALISED', 'system', 0, ['schools' => count($schools), 'note' => 'Schema created and role accounts seeded'], ['id' => 0, 'name' => 'system', 'role' => 'system']);
}

function seed_demo(): void
{
    global $CFG;
    mt_srand(2027);
    $pw = password_hash($CFG['demo_password'], PASSWORD_DEFAULT);
    $fac = [
        ['ENG', 'Prof. Neha Kulkarni', 'Computer Science & Engineering'], ['ENG', 'Dr. Rohan Deshmukh', 'AI & Data Science'],
        ['ENG', 'Dr. Sneha Patil', 'Cyber Security'], ['ENG', 'Prof. Amit Joshi', 'Mechanical Engineering'],
        ['MGT', 'Dr. Kavita Rao', 'MBA'], ['MGT', 'Prof. Vikram Shah', 'Business Analytics'],
        ['LAW', 'Dr. Meera Iyer', 'Law'], ['DES', 'Prof. Arjun Mehta', 'Product Design'],
        ['SCI', 'Dr. Pooja Nair', 'Chemistry'], ['ARC', 'Ar. Sameer Gokhale', 'Architecture'],
        ['LA', 'Dr. Ritu Banerjee', 'Psychology'], ['FM', 'Prof. Kunal Verma', 'Journalism & Mass Communication'],
    ];
    foreach ([['journal', 'International Journal of Universal Research & Technology', 'DEMO entry — cloned/hijacked journal alert'],
              ['publisher', 'Rapid Global Publications', 'DEMO entry — pay-to-publish with no peer review'],
              ['issn', '9999-0001', 'DEMO entry — ISSN not registered with ISSN portal']] as [$kd, $vv, $rr])
        insert('watchlist', ['kind' => $kd, 'value' => $vv, 'reason' => $rr, 'added_by' => 'IQAC Coordinator', 'active' => 1, 'created_at' => now()]);
    $users = [];
    foreach ($fac as $i => [$code, $name, $dept]) {
        $sid = (int)val('SELECT id FROM schools WHERE code=?', [$code]);
        $email = 'faculty' . ($i + 1) . '@adypu.demo';
        $id = insert('users', ['name' => $name, 'email' => $email, 'erp_id' => 'SE' . (1800 + $i), 'password_hash' => $pw, 'role' => 'faculty',
            'school_id' => $sid, 'department' => $dept, 'designation' => 'Assistant Professor', 'active' => 1, 'created_at' => now()]);
        $gc = mt_rand(40, 1400);
        update('users', ['orcid' => sprintf('0000-000%d-%04d-%04d', mt_rand(1, 3), mt_rand(1000, 9999), mt_rand(1000, 9999)), 'scopus_id' => (string)mt_rand(57000000000, 58999999999),
            'scopus_h' => (string)mt_rand(2, 14), 'scopus_cites' => (string)(int)($gc * .6), 'gs_h' => (string)mt_rand(4, 20), 'gs_i10' => (string)mt_rand(2, 30), 'gs_cites' => (string)$gc, 'metrics_updated' => now()], $id);
        $users[] = one('SELECT * FROM users WHERE id=?', [$id]);
    }
    $titles = [
        'Federated Intrusion Detection for Smart Campus IoT Networks', 'Explainable Deep Learning for Early Autism Screening from Facial Cues',
        'Lightweight Post-Quantum Key Exchange for Constrained IoT Devices', 'Digital Twin Framework for Predictive Maintenance of CNC Machines',
        'Graph Neural Networks for Credit Card Default Prediction', 'TinyML-Based Soil Moisture Forecasting for Smallholder Farms',
        'Impact of DEI Initiatives on Organisational Performance in Indian IT Firms', 'Consumer Trust in UPI-Based Micro Payments: An Empirical Study',
        'Data Protection Act 2023 and the Right to Be Forgotten in India', 'Biophilic Design Strategies for Affordable Urban Housing',
        'Green Synthesis of Silver Nanoparticles Using Moringa Leaf Extract', 'Climate-Responsive Courtyard Design in Pune Residential Buildings',
        'Mindfulness Interventions and Academic Stress among Engineering Students', 'Misinformation Spread on Regional-Language WhatsApp Groups',
        'Vision Transformer Approach to Medical Image Deepfake Detection', 'Agentic AI Workflows for Automated Code Review',
        'Smart Attendance System Using Bluetooth Low Energy Beacons', 'Sustainable Packaging Design for D2C Food Brands',
        'SDN-Based Secure Routing for VANETs', 'Blockchain-Enabled Academic Credential Verification', 'AI-Driven Insurance Claims Triage',
        'Low-Resource NLP for Santali Using Small Language Models', 'Robotic Arm Path Planning with Reinforcement Learning', 'Edge AI for Real-Time Air Quality Monitoring',
    ];
    $venues = ['IEEE Access', 'Scientific Reports', 'Multimedia Tools and Applications', 'Journal of Cleaner Production', 'Computers & Security', 'Indian Journal of Law and Technology', 'Journal of Business Research', 'Materials Today: Proceedings'];
    $publishers = ['IEEE', 'Springer Nature', 'Elsevier', 'Taylor & Francis', 'Wiley', 'CRC Press'];
    $types = ['journal', 'journal', 'journal', 'conf', 'conf', 'chapter', 'book', 'patent', 'patent', 'copyright', 'design', 'project', 'project', 'consultancy', 'training', 'phd', 'phd', 'award', 'talk', 'editorial', 'event', 'mou', 'mou', 'startup'];
    $cmtFwd = ['Details verified against Scopus. Forwarded.', 'Verified affiliation and proof. Recommended.', 'All good. Recommended for approval.', 'Checked indexing on SJR. Forwarded.', ''];
    $cmtRet = ['Please upload the first page showing ADYPU affiliation.', 'DOI link is not resolving — please correct.', 'Quartile mismatch with SJR 2025 — please verify and update.', 'Proof file is unreadable; re-upload a clear PDF.'];
    $cmtPrev = ['Please re-verify indexing; journal appears discontinued in Scopus.', 'School-level verification checklist incomplete.'];
    $cmtRej = ['Journal found on cloned/hijacked list. Cannot be counted.', 'Duplicate entry — already claimed by co-author under another reference.'];

    /* plan every item's timeline, then execute all events in global time order so the audit chain is chronological */
    $events = [];
    $N = 84; $now = time();
    for ($k = 0; $k < $N; $k++) {
        $u = $users[$k % count($users)];
        if ($k >= count($users) && mt_rand(0, 2) === 0) $u = $users[mt_rand(0, 3)]; // engineering a bit busier
        $t = $now - mt_rand(1, 75) * 86400 - mt_rand(0, 80000);
        $events[] = [$t, $k, 'submit', $u];
        $lvl = 1; $guard = 0;
        $steps = ($now - $t) < 28 * 86400 ? mt_rand(0, 3) : 14; // recent items are still mid-way
        while ($guard++ < $steps) {
            $t += (int)(mt_rand(3, 60) / 10 * 86400);
            if ($t > $now) break;
            $r = mt_rand(1, 100);
            if ($r <= 72) { $events[] = [$t, $k, 'forward', $lvl]; if ($lvl === 4) break; $lvl++; }
            elseif ($r <= 84) { $events[] = [$t, $k, 'return_faculty', $lvl]; if (mt_rand(0, 3) === 0) break; $t += (int)(mt_rand(5, 30) / 10 * 86400); if ($t > $now) break; $events[] = [$t, $k, 'resubmit', $u]; }
            elseif ($r <= 89 && $lvl > 1) { $events[] = [$t, $k, 'return_prev', $lvl]; $lvl--; }
            elseif ($r <= 90) { $events[] = [$t, $k, 'reject', $lvl]; break; }
            elseif ($now - $t < 9 * 86400) break; // left pending (recent items only)
        }
    }
    usort($events, fn($a, $b) => $a[0] <=> $b[0]);

    $ids = [];
    $dir = $CFG['upload_dir']; if (!is_dir($dir)) mkdir($dir, 0775, true);
    foreach ($events as [$t, $k, $ev, $x]) {
        $ts = date('Y-m-d H:i:s', $t);
        if ($ev === 'submit') {
            $u = $x; $ptype = $types[$k % count($types)];
            $title = $titles[$k % count($titles)];
            if ($k >= count($titles)) $title = ['A Comparative Study of ', 'Towards Scalable ', 'An Empirical Evaluation of ', 'Deploying '][intdiv($k, count($titles)) % 3] . lcfirst($title) . [' in Maharashtra', ' for Indian Universities', ': Field Evidence from Pune'][($k + intdiv($k, count($titles))) % 3];
            if ($k === 30) $title = $titles[2]; // deliberate co-author duplicate for the demo
            $data = demo_fields($ptype, $title, $u, $ts, $venues, $publishers);
            if ($k === 48) { $data['journal'] = 'International Journal of Universal Research & Technology'; $data['publisher'] = 'Rapid Global Publications'; $data['quartile'] = 'Not ranked'; }
            $pdf = "%PDF-1.4\n% Demo proof for: $title\n";
            $proof = store_proof($pdf, 'proof_' . ($k + 1) . '.pdf', 'pdf');
            $ay = date('n', $t) >= 6 ? date('Y', $t) . '-' . date('y', $t + 365 * 86400) : (date('Y', $t) - 1) . '-' . date('y', $t);
            $row = ['school_id' => $u['school_id'], 'department' => $u['department'], 'ay' => $ay, 'ptype' => $ptype] + build_row($ptype, $data) + [
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'sdgs' => implode(',', array_rand(array_flip([4, 9, 3, 11, 8, 13]), 2)),
                'proof_file' => $proof['proof_file'], 'proof_name' => $proof['proof_name'], 'proof_hash' => $proof['proof_hash'],
                'proof_link' => mt_rand(0, 3) ? 'https://drive.google.com/demo-proof-' . ($k + 1) : '',
            ];
            $ids[$k] = wf_submit($u, $row, null, $ts);
            continue;
        }
        if (!isset($ids[$k])) continue;
        $s = one('SELECT * FROM submissions WHERE id=?', [$ids[$k]]);
        if ($ev === 'resubmit') {
            if ($s['status'] !== 'RETURNED') continue;
            $owner = one('SELECT * FROM users WHERE id=?', [$s['user_id']]);
            wf_submit($owner, ['proof_link' => 'https://drive.google.com/demo-proof-rev-' . ($k + 1), '_note' => 'Corrected as advised and re-uploaded proof.'], $s, $ts);
            continue;
        }
        if ($s['status'] !== 'PENDING') continue;
        $lvl = (int)$s['current_level'];
        $role = LEVELS[$lvl]['role'];
        $actor = $lvl <= 2 ? one('SELECT * FROM users WHERE role=? AND school_id=?', [$role, $s['school_id']]) : one('SELECT * FROM users WHERE role=?', [$role]);
        $cmt = match ($ev) { 'forward' => $cmtFwd[array_rand($cmtFwd)], 'return_faculty' => $cmtRet[array_rand($cmtRet)], 'return_prev' => $cmtPrev[array_rand($cmtPrev)], 'reject' => $cmtRej[array_rand($cmtRej)] };
        if ($ev === 'return_prev' && $lvl <= 1) continue;
        $check = $ev === 'forward' ? array_keys(REVIEW_CHECKLIST) : array_slice(array_keys(REVIEW_CHECKLIST), 0, 2);
        wf_decide($s, $actor, $ev, $cmt, $check, $ts);
    }
    /* demo delegation: the ENG Dean is away this week; an Associate Dean decides on their behalf */
    $eng = (int)val("SELECT id FROM schools WHERE code='ENG'");
    $ad = insert('users', ['name' => 'Associate Dean – ENG', 'email' => 'assocdean.eng@adypu.demo', 'erp_id' => 'ADEAN01', 'password_hash' => $pw, 'role' => 'faculty',
        'school_id' => $eng, 'department' => 'Computer Science & Engineering', 'designation' => 'Associate Dean – Academics', 'active' => 1, 'created_at' => now()]);
    $dean = one("SELECT * FROM users WHERE role='dean' AND school_id=?", [$eng]);
    insert('delegations', ['from_user' => $dean['id'], 'to_user' => $ad, 'start_date' => date('Y-m-d', $now - 86400), 'end_date' => date('Y-m-d', $now + 6 * 86400), 'reason' => 'Attending accreditation visit (demo)', 'active' => 1, 'created_at' => date('Y-m-d H:i:s', $now - 86400)]);
    audit('DELEGATION_CREATED', 'delegation', 1, ['to' => 'Associate Dean – ENG', 'reason' => 'demo'], $dean);
    run_escalations(true, $now);
    q('UPDATE notifications SET is_read=1 WHERE created_at < ?', [date('Y-m-d H:i:s', $now - 5 * 86400)]);
}

function demo_fields(string $ptype, string $title, array $u, string $ts, array $venues, array $publishers): array
{
    $t = pub_type($ptype); $d = [];
    $authors = $u['name'] . ', ' . ['A. Kulkarni', 'S. Rao', 'P. Deshpande', 'M. Khan'][mt_rand(0, 3)] . ', ' . ['R. Gupta', 'T. Nair', 'V. Patil'][mt_rand(0, 2)];
    foreach ($t['fields'] as $k => [$label, $in, $req, $opts]) {
        if ($in === 'select') { $d[$k] = $k === 'affiliation' ? (mt_rand(0, 9) ? 'Yes' : 'No') : (($k === 'commercialized' && mt_rand(0, 2)) ? $opts[0] : $opts[mt_rand(0, count($opts) - 1)]); continue; }
        if ($in === 'number') {
            $d[$k] = match ($k) {
                'amount_sanctioned' => (string)(mt_rand(3, 45) * 100000), 'amount_received' => '', 'amount' => (string)(mt_rand(5, 80) * 10000), 'received' => '',
                'duration' => (string)[12, 18, 24, 36][mt_rand(0, 3)], 'participants' => (string)mt_rand(25, 140), 'reviews' => (string)mt_rand(3, 18),
                'revenue', 'funding', 'sponsor_amount' => mt_rand(0, 2) ? '' : (string)(mt_rand(1, 20) * 25000), default => '',
            };
            if ($k === 'amount_received' && isset($d['amount_sanctioned'])) $d[$k] = (string)(int)($d['amount_sanctioned'] * mt_rand(30, 100) / 100);
            if ($k === 'received' && isset($d['amount'])) $d[$k] = (string)(int)($d['amount'] * mt_rand(50, 100) / 100);
            if ($ptype === 'award' && $k === 'amount') $d[$k] = mt_rand(0, 1) ? '25000' : '';
            if (!$req && $d[$k] === '') continue;
            if ($req && $d[$k] === '') $d[$k] = (string)(mt_rand(1, 10) * 50000);
            continue;
        }
        if ($in === 'month') { $d[$k] = substr($ts, 0, 7); continue; }
        if ($in === 'date') { $d[$k] = substr($ts, 0, 10); continue; }
        if (!$req && mt_rand(0, 2) === 0) { $d[$k] = ''; continue; }
        $d[$k] = match ($k) {
            'title' => match ($ptype) {
                'award' => ['Best Paper Award – IEEE ICCCNT 2026', 'Young Researcher Award', 'Recognition as Ph.D. Research Guide', 'Excellence in Research Award'][mt_rand(0, 3)],
                'event' => ['International Conference on Smart Systems (ICSS-2026)', 'Workshop on IPR and Patent Drafting', 'FDP on Research Methodology & Scientific Writing', 'Entrepreneurship Bootcamp 2026'][mt_rand(0, 3)],
                'mou' => ['Joint research on edge AI for smart campuses', 'Faculty and student exchange programme', 'Industry internships for final-year students', 'Shared high-performance computing lab'][mt_rand(0, 3)],
                'startup' => ['AgriSense Analytics Pvt. Ltd.', 'MediScan AI', 'CampusPay Technologies', 'GreenGrid Energy Solutions'][mt_rand(0, 3)],
                'training' => ['Python for Data Analytics – corporate batch', 'Cyber Security Awareness for Bank Staff', 'Leadership Development Programme for Plant Managers'][mt_rand(0, 2)],
                'consultancy' => 'Technical consultancy: ' . lcfirst($title),
                'design' => ['Ergonomic Smart Classroom Desk', 'Modular Solar Street-Light Housing', 'Foldable Lab Safety Shield'][mt_rand(0, 2)],
                default => $title,
            },
            'chapter' => $title,
            'pi', 'consultants', 'trainers', 'speaker', 'member', 'awardee', 'organisers', 'coordinator', 'creators' => $u['name'],
            'founders' => $u['name'] . ', student team', 'scholar' => ['Ms. Priya Shinde', 'Mr. Akash More', 'Ms. Sana Shaikh', 'Mr. Vivek Jadhav'][mt_rand(0, 3)],
            'copi' => ['Dr. S. Rao', 'Prof. A. Kulkarni', ''][mt_rand(0, 2)], 'applicants' => 'Ajeenkya D Y Patil University, Pune',
            'agency' => ['DST-SERB', 'AICTE', 'ICSSR', 'DBT', 'Tata Motors CSR', 'ADYPU Seed Grant'][mt_rand(0, 5)], 'scheme' => ['CRG', 'RPS', 'IMPRINT', 'Seed Grant'][mt_rand(0, 3)],
            'sanction_no' => 'SAN/' . mt_rand(1000, 9999) . '/2026', 'agreement_no' => 'WO-' . mt_rand(10000, 99999), 'order_no' => 'INV-' . mt_rand(1000, 9999),
            'client' => ['Bajaj Auto Ltd.', 'Pune Municipal Corporation', 'Persistent Systems', 'Bharat Forge', 'MIDC Pune'][mt_rand(0, 4)],
            'university' => 'Ajeenkya D Y Patil University, Pune', 'reg_no' => $ptype === 'copyright' ? 'SW-' . mt_rand(10000, 99999) . '/2026' : 'PRN' . mt_rand(100000, 999999),
            'body' => ['IEEE', 'AICTE', 'Government of Maharashtra', 'Elsevier', 'ISTE'][mt_rand(0, 4)], 'event' => 'ICAIS 2026', 'organizer' => ['COEP Technological University', 'IIT Bombay', 'Savitribai Phule Pune University'][mt_rand(0, 2)],
            'partner' => ['Infosys Ltd.', 'University of Twente', 'C-DAC Pune', 'KPIT Technologies', 'Deakin University'][mt_rand(0, 4)], 'incubator' => 'ADYPU Innovation & Incubation Centre',
            'sponsor' => 'AICTE-ATAL', 'diary_no' => mt_rand(10000, 99999) . '/2026-CO/SW', 'language' => 'English', 'first_pub_year' => '2026', 'journal_issue' => mt_rand(30, 52) . '/2026',
            'licensee' => 'Persistent Systems', 'link' => 'https://drive.google.com/demo-link', 'design_no' => 'D-' . mt_rand(400000, 499999), 'loc_class' => '06-03', 'journal_no' => mt_rand(30, 52) . '/2026',
            'fellowship' => ['UGC-JRF', 'Institutional fellowship', ''][mt_rand(0, 2)], 'outcomes', 'deliverables' => 'Two Scopus papers, one patent filed and a working prototype.',
            'book' => 'Advances in Intelligent Systems and Applications',
            'authors', 'inventors' => $authors,
            'journal', 'conference', 'proceedings' => $venues[mt_rand(0, count($venues) - 1)],
            'publisher' => $publishers[mt_rand(0, count($publishers) - 1)],
            'issn' => '2169-3536', 'isbn' => '978-93-' . mt_rand(1000, 9999) . '-' . mt_rand(100, 999) . '-' . mt_rand(0, 9),
            'pages' => 'pp. ' . ($p = mt_rand(10, 300)) . '–' . ($p + mt_rand(6, 14)), 'issue' => 'Issue ' . mt_rand(1, 12), 'volume' => 'Vol. ' . mt_rand(8, 15),
            'impact' => (string)(mt_rand(15, 75) / 10), 'doi' => 'https://doi.org/10.' . mt_rand(1000, 1200) . '/demo.' . mt_rand(100000, 999999),
            'institution' => 'Ajeenkya D Y Patil University, Pune', 'venue', 'place' => 'Pune, India',
            'department' => $u['department'], 'application_no' => '2026' . mt_rand(10, 99) . '0' . mt_rand(10000, 99999), 'country' => 'India',
            'office' => $ptype === 'design' ? 'Patent Office, Kolkata' : 'Indian Patent Office', 'field' => $u['department'], 'total_pages' => (string)mt_rand(180, 420), 'reg_no' => 'SW-' . mt_rand(10000, 99999) . '/2026',
            default => ucfirst($k) . ' detail',
        };
    }
    return $d;
}
