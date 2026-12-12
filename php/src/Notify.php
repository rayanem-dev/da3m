<?php
/**
 * Notifications : boîte dans l'application + e-mail + SMS (selon les réglages de l'école et les préférences de chacun). Miroir de Notify.gs.
 * Messages dans la langue de l'utilisateur (fr / ar / en). Rappels de séance, relances, génération des séances : tout se fait dans tick() (cron.php).
 */
final class Notify {
    const ALWAYS = ['horaire_demande', 'horaire_reponse', 'licence', 'derogation_demande', 'derogation_reponse', 'cloture_ecart'];
    private static function D($s): string { return Dates::frDate((string)$s); }
    private static function M($n): string { return Format::money($n); }
    private static function v(array $c, string $k): string { $x = $c[$k] ?? ''; return is_float($x) ? Format::s($x) : (string)$x; }
    /** Gabarit d'un message : ['t' => titre, 'b' => corps]. */
    public static function render(string $type, string $lang, ?array $c = null): array {
        $c = $c ?? []; $l = in_array($lang, ['fr', 'ar', 'en'], true) ? $lang : 'fr'; $D = fn($k) => self::D($c[$k] ?? ''); $M = fn($k) => self::M($c[$k] ?? 0); $v = fn($k) => self::v($c, $k);
        $g = $v('g'); $h = $v('h'); $s = !empty($c['s']) ? ' — ' . $c['s'] : '';
        $q = $c['q'] ?? ''; $e = $v('e');
        switch ($type) {
            case 'rappel_veille': return ['fr' => ['t' => 'Séance demain', 'b' => "$g demain à $h$s"], 'ar' => ['t' => 'حصة غدًا', 'b' => "$g غدًا على الساعة $h$s"], 'en' => ['t' => 'Class tomorrow', 'b' => "$g tomorrow at $h$s"]][$l];
            case 'rappel_1h': return ['fr' => ['t' => 'Séance dans 1 heure', 'b' => "$g à $h$s"], 'ar' => ['t' => 'حصة بعد ساعة', 'b' => "$g على الساعة $h$s"], 'en' => ['t' => 'Class in 1 hour', 'b' => "$g at $h$s"]][$l];
            case 'horaire': {
                $m = !empty($c['m']) ? ' (' . $c['m'] . ')' : '';
                $fr = !empty($c['annule']) ? 'Séance du ' . $D('d') . ' à ' . $h . ' annulée' . $m : (!empty($c['deplace']) ? 'Séance du ' . $D('ancien_d') . ' ' . $v('ancien_h') . ' déplacée au ' . $D('d') . ' à ' . $h : (!empty($c['nouveau']) ? 'Nouvelle séance le ' . $D('d') . ' à ' . $h : "L'emploi du temps du groupe a changé : consultez le calendrier."));
                $ar = !empty($c['annule']) ? 'أُلغيت حصة ' . $D('d') . ' على الساعة ' . $h . $m : (!empty($c['deplace']) ? 'نُقلت حصة ' . $D('ancien_d') . ' ' . $v('ancien_h') . ' إلى ' . $D('d') . ' على الساعة ' . $h : (!empty($c['nouveau']) ? 'حصة جديدة يوم ' . $D('d') . ' على الساعة ' . $h : 'تغيّر جدول المجموعة: راجعوا الجدول.'));
                $en = !empty($c['annule']) ? 'Class of ' . $D('d') . ' at ' . $h . ' cancelled' . $m : (!empty($c['deplace']) ? 'Class of ' . $D('ancien_d') . ' ' . $v('ancien_h') . ' moved to ' . $D('d') . ' at ' . $h : (!empty($c['nouveau']) ? 'New class on ' . $D('d') . ' at ' . $h : 'The group schedule changed: see the calendar.'));
                return ['fr' => ['t' => "Changement d'horaire — $g", 'b' => $fr], 'ar' => ['t' => "تغيير في التوقيت — $g", 'b' => $ar], 'en' => ['t' => "Schedule change — $g", 'b' => $en]][$l];
            }
            case 'annonce': $t = $v('t'); return ['fr' => ['t' => 'Annonce', 'b' => $t], 'ar' => ['t' => 'إعلان', 'b' => $t], 'en' => ['t' => 'Announcement', 'b' => $t]][$l];
            case 'absence': return ['fr' => ['t' => 'Absence', 'b' => "$e était absent(e) au cours $g du " . $D('d')], 'ar' => ['t' => 'غياب', 'b' => "تغيّب $e عن حصة $g بتاريخ " . $D('d')], 'en' => ['t' => 'Absence', 'b' => "$e was absent from $g on " . $D('d')]][$l];
            case 'paiement_du': {
                $m = $M('m'); $d = $D('d'); $ret = $q === 'retard';
                return ['fr' => ['t' => $ret ? 'Paiement en retard' : 'Paiement à venir', 'b' => "$e : $m" . ($q === 'avant' ? " à régler avant le $d" : ($q === 'jour' ? " à régler aujourd'hui" : " en retard depuis le $d"))],
                    'ar' => ['t' => $ret ? 'دفع متأخر' : 'دفع قريب', 'b' => "$e : $m" . ($q === 'avant' ? " يُدفع قبل $d" : ($q === 'jour' ? ' يُدفع اليوم' : " متأخر منذ $d"))],
                    'en' => ['t' => $ret ? 'Payment overdue' : 'Payment due soon', 'b' => "$e: $m" . ($q === 'avant' ? " due before $d" : ($q === 'jour' ? ' due today' : " overdue since $d"))]][$l];
            }
            case 'paiement_recu': $m = $M('m'); $r = $v('r'); return ['fr' => ['t' => 'Paiement reçu', 'b' => "$m pour $e — reçu $r"], 'ar' => ['t' => 'تم استلام الدفع', 'b' => "$m عن $e — وصل $r"], 'en' => ['t' => 'Payment received', 'b' => "$m for $e — receipt $r"]][$l];
            case 'fichier': $t = $v('t'); return ['fr' => ['t' => "Nouveau fichier — $g", 'b' => $t], 'ar' => ['t' => "ملف جديد — $g", 'b' => $t], 'en' => ['t' => "New file — $g", 'b' => $t]][$l];
            case 'evaluation': $mo = $v('mois'); return ['fr' => ['t' => 'Évaluation publiée', 'b' => "Le suivi de $e ($mo) est disponible."], 'ar' => ['t' => 'تقييم جديد', 'b' => "متابعة $e ($mo) متوفرة."], 'en' => ['t' => 'Evaluation published', 'b' => "The progress report of $e ($mo) is available."]][$l];
            case 'message': $de = $v('de'); return ['fr' => ['t' => 'Nouveau message', 'b' => "De $de"], 'ar' => ['t' => 'رسالة جديدة', 'b' => "من $de"], 'en' => ['t' => 'New message', 'b' => "From $de"]][$l];
            case 'horaire_demande': $p = $v('p'); $an = ($c['t'] ?? '') === 'annuler'; $d = $D('d');
                return ['fr' => ['t' => 'Demande du prof', 'b' => "$p demande " . ($an ? "l'annulation" : 'le déplacement') . " de la séance $g du $d"], 'ar' => ['t' => 'طلب من الأستاذ', 'b' => "$p يطلب " . ($an ? 'إلغاء' : 'نقل') . " حصة $g بتاريخ $d"], 'en' => ['t' => 'Teacher request', 'b' => "$p asks to " . ($an ? 'cancel' : 'move') . " the $g class of $d"]][$l];
            case 'horaire_reponse': $ok = !empty($c['ok']); $r = !empty($c['r']) ? ' — ' . $c['r'] : '';
                return ['fr' => ['t' => 'Réponse à votre demande', 'b' => ($ok ? 'Acceptée' : 'Refusée') . $r], 'ar' => ['t' => 'الرد على طلبكم', 'b' => ($ok ? 'مقبول' : 'مرفوض') . $r], 'en' => ['t' => 'Reply to your request', 'b' => ($ok ? 'Accepted' : 'Declined') . $r]][$l];
            case 'bilan_jour': $d = $D('d'); $E = $M('e'); $n = $v('n'); $S = $M('s'); $R = $M('r'); $qui = !empty($c['qui']) ? ' — ' . $c['qui'] : '';
                return ['fr' => ['t' => "Bilan de caisse du $d", 'b' => "Encaissé $E ($n paiement(s))$qui · Dépensé $S · Solde $R"], 'ar' => ['t' => "حصيلة صندوق $d", 'b' => "المحصَّل $E ($n دفعة)$qui · المصروف $S · الرصيد $R"], 'en' => ['t' => "Cash report of $d", 'b' => "Collected $E ($n payment(s))$qui · Spent $S · Balance $R"]][$l];
            case 'derogation_demande': $p = $v('p'); $r = $v('r'); $m = $M('m'); $mo = $v('mo');
                return ['fr' => ['t' => 'Demande de dérogation', 'b' => "$p demande l'annulation du paiement $r ($m) : $mo"], 'ar' => ['t' => 'طلب استثناء', 'b' => "$p يطلب إلغاء الدفعة $r ($m) : $mo"], 'en' => ['t' => 'Exception request', 'b' => "$p asks to cancel payment $r ($m): $mo"]][$l];
            case 'derogation_reponse': $ok = !empty($c['ok']); $r = $v('r'); $rep = $v('rep');
                return ['fr' => ['t' => 'Réponse à votre demande de dérogation', 'b' => ($ok ? 'Accordée' : 'Refusée') . ($r !== '' ? " — paiement $r" : '') . ($rep !== '' ? " — $rep" : '')], 'ar' => ['t' => 'الرد على طلب الاستثناء', 'b' => ($ok ? 'مقبول' : 'مرفوض') . ($r !== '' ? " — الدفعة $r" : '') . ($rep !== '' ? " — $rep" : '')], 'en' => ['t' => 'Reply to your exception request', 'b' => ($ok ? 'Granted' : 'Declined') . ($r !== '' ? " — payment $r" : '') . ($rep !== '' ? " — $rep" : '')]][$l];
            case 'cloture_ecart': $p = $v('p'); $a = $M('a'); $cc = $M('c'); $sg = ((float)($c['e'] ?? 0)) > 0 ? '+' : ''; $ee = $sg . $M('e');
                return ['fr' => ['t' => 'Écart de caisse', 'b' => "$p : espèces attendues $a, comptées $cc (écart $ee)"], 'ar' => ['t' => 'فرق في الصندوق', 'b' => "$p : المنتظر $a، المعدود $cc (الفرق $ee)"], 'en' => ['t' => 'Cash difference', 'b' => "$p: expected cash $a, counted $cc (difference $ee)"]][$l];
            case 'licence': $j = (float)($c['j'] ?? 0); $js = Format::s($j);
                $qf = $j < 0 ? '' : ($j == 0 ? "aujourd'hui" : ($j == 1 ? 'demain' : "dans $js jours"));
                $qa = $j < 0 ? '' : ($j == 0 ? 'اليوم' : ($j == 1 ? 'غدًا' : ($j == 2 ? 'بعد يومين' : ($j <= 10 ? "بعد $js أيام" : "بعد $js يومًا"))));
                $qe = $j < 0 ? '' : ($j == 0 ? 'today' : ($j == 1 ? 'tomorrow' : "in $js days"));
                return ['fr' => ['t' => $qf !== '' ? "Licence Siraj : se termine $qf" : 'Licence Siraj terminée', 'b' => ($qf !== '' ? "Votre licence Siraj se termine $qf." : 'Votre licence Siraj est terminée.') . " Pour continuer à utiliser Siraj sans interruption (élèves, paiements, espace parents), pensez à la renouveler auprès de JawlaDev. Sans renouvellement, l'école passe en lecture seule."],
                    'ar' => ['t' => $qa !== '' ? "ترخيص سراج: ينتهي $qa" : 'انتهى ترخيص سراج', 'b' => ($qa !== '' ? "ينتهي ترخيص سراج $qa." : 'انتهى ترخيص سراج.') . ' لمواصلة استعمال سراج دون انقطاع (التلاميذ، المدفوعات، فضاء الأولياء)، جدّدوه لدى JawlaDev. دون تجديد، تصبح المدرسة للقراءة فقط.'],
                    'en' => ['t' => $qe !== '' ? "Siraj licence ends $qe" : 'Siraj licence has ended', 'b' => ($qe !== '' ? "Your Siraj licence ends $qe." : 'Your Siraj licence has ended.') . ' To keep using Siraj without interruption (students, payments, parent space), renew it with JawlaDev. Without renewal, the school becomes read-only.']][$l];
        }
        return ['t' => $type, 'b' => ''];
    }
    /** Quota d'e-mails : plafond de 40 par école et par tranche de 6 h. */
    private static function mailAllowed(): bool { return Format::allow('MAILD_' . Store::tenantCode() . '_' . Dates::today() . '_' . intdiv((int)substr(Dates::now(), 11, 2), 6), 40, 21600); }

    /** Envoie la notification à chaque utilisateur (boîte + e-mail + SMS), en respectant les réglages de l'école et les préférences. */
    public static function toUsers(array $ids, string $type, ?array $ctx = null, ?array $opts = null): int {
        $opts = $opts ?? []; $p = Params::get(); $n = 0;
        if (!in_array($type, self::ALWAYS, true) && ($p['notif_' . $type] ?? '1') === '0') return 0;
        $users = []; foreach (Users::list() as $u) $users[$u['id']] = $u;
        $rows = Store::readTable('Notifs'); $have = []; if (!empty($opts['cle'])) foreach ($rows as $r) if ($r['cle'] !== '') $have[$r['cle'] . '|' . $r['user_id']] = 1;
        $seen = [];
        foreach ($ids as $id) {
            $u = $users[$id] ?? null; if (!$u || $u['actif'] !== '1' || isset($seen[$id])) continue; $seen[$id] = 1;
            if (!in_array($type, self::ALWAYS, true) && in_array($type, explode(',', (string)$u['notif_off']), true)) continue;
            if (!empty($opts['cle']) && isset($have[$opts['cle'] . '|' . $id])) continue;
            $msg = self::render($type, Users::lang($u), $ctx);
            $rows[] = ['id' => newId('T'), 'user_id' => $id, 'type' => $type, 'titre' => $msg['t'], 'corps' => $msg['b'], 'date' => Dates::now(), 'lu' => '0', 'cle' => $opts['cle'] ?? ''];
            $n++;
            if ($p['email_notifs'] === '1' && $u['email'] !== '' && empty($opts['sans_email']) && Users::canal($u, 'email') && self::mailAllowed()) {
                try { Mail::send(['to' => $u['email'], 'subject' => ($p['nom'] ?: 'Siraj') . ' — ' . $msg['t'], 'body' => $msg['b'] . "\n\n— " . ($p['nom'] ?: 'Siraj') . "\n" . Tenants::lien(Store::tenantCode())]); } catch (Throwable $e) { error_log('E-mail non envoyé : ' . $e->getMessage()); }
            }
            if (empty($opts['sans_sms'])) Sms::notify($u, $type, $msg);
        }
        if ($n) { if (count($rows) > 4000) $rows = array_slice($rows, count($rows) - 3000); Store::writeTable('Notifs', $rows); }
        return $n;
    }
    public static function groupAudience($groupeId, bool $includeProf = false): array {
        $g = Groups::get($groupeId); if (!$g) return []; $ids = []; $eleves = []; foreach (Students::list() as $e) $eleves[$e['id']] = $e;
        foreach (Store::readTable('Inscriptions') as $i) if ($i['groupe_id'] === $groupeId && $i['statut'] === 'active' && isset($eleves[$i['eleve_id']]) && $eleves[$i['eleve_id']]['parent_id'] !== '') $ids[] = $eleves[$i['eleve_id']]['parent_id'];
        if ($includeProf && $g['prof_id'] !== '') $ids[] = $g['prof_id'];
        return $ids;
    }
    public static function toGroup($groupeId, string $type, ?array $ctx = null, ?array $opts = null): int { $opts = $opts ?? []; return self::toUsers(self::groupAudience($groupeId, !empty($opts['include_prof'])), $type, $ctx, $opts); }
    private static function staffWith(string $droit): array { return array_values(array_map(fn($u) => $u['id'], array_filter(Users::list(), fn($u) => $u['actif'] === '1' && Users::has($u, $droit)))); }
    public static function toStaff(string $droit, string $type, ?array $ctx = null, ?array $opts = null): int { return self::toUsers(self::staffWith($droit), $type, $ctx, $opts); }
    /** Cible d'une annonce : { tous, roles:[], niveaux:[], groupes:[], users:[] } → identifiants d'utilisateurs. */
    public static function audience(?array $cible): array {
        $cible = $cible ?? []; $ids = []; $users = array_filter(Users::list(), fn($u) => $u['actif'] === '1'); $eleves = Students::list(); $ins = array_filter(Store::readTable('Inscriptions'), fn($i) => $i['statut'] === 'active'); $groups = Groups::list();
        if (!empty($cible['tous'])) foreach ($users as $u) $ids[$u['id']] = 1;
        foreach (($cible['roles'] ?? []) as $r) foreach ($users as $u) if ($u['role'] === $r) $ids[$u['id']] = 1;
        foreach (($cible['users'] ?? []) as $id) $ids[$id] = 1;
        foreach (($cible['niveaux'] ?? []) as $nid) { foreach ($eleves as $e) if ($e['niveau_id'] === $nid && $e['parent_id'] !== '') $ids[$e['parent_id']] = 1; foreach ($groups as $g) if ($g['niveau_id'] === $nid && $g['prof_id'] !== '') $ids[$g['prof_id']] = 1; }
        foreach (($cible['groupes'] ?? []) as $gid) {
            foreach ($groups as $g) if ($g['id'] === $gid && $g['prof_id'] !== '') $ids[$g['prof_id']] = 1;
            foreach ($ins as $i) if ($i['groupe_id'] === $gid) foreach ($eleves as $e) if ($e['id'] === $i['eleve_id'] && $e['parent_id'] !== '') $ids[$e['parent_id']] = 1;
        }
        return array_map('strval', array_keys($ids));
    }
    public static function inbox(array $user, $limit = null): array {
        $rows = array_values(array_filter(Store::readTable('Notifs'), fn($r) => $r['user_id'] === $user['id'])); usort($rows, fn($a, $b) => strcmp($b['date'], $a['date']));
        return ['non_lues' => count(array_filter($rows, fn($r) => $r['lu'] !== '1')), 'liste' => array_slice($rows, 0, $limit ?: 60)];
    }
    public static function unread(array $user): int { return count(array_filter(Store::readTable('Notifs'), fn($r) => $r['user_id'] === $user['id'] && $r['lu'] !== '1')); }
    public static function markRead(array $user, $id = null): bool {
        $rows = Store::readTable('Notifs'); $ch = false;
        foreach ($rows as $k => $r) if ($r['user_id'] === $user['id'] && $r['lu'] !== '1' && (!$id || $r['id'] === $id)) { $rows[$k]['lu'] = '1'; $ch = true; }
        if ($ch) Store::writeTable('Notifs', $rows); return true;
    }
    // ----- Planificateur (toutes les 15 à 30 minutes, école par école) -----
    private static function seancesFor(string $date): array { return array_values(array_filter(Seances::list(), fn($s) => $s['date'] === $date && $s['statut'] !== 'annulee')); }
    public static function tick(): array {
        $now = Dates::now(); $today = substr($now, 0, 10); $hm = substr($now, 11); $p = Params::get(); $out = ['rappels' => 0, 'relances' => 0, 'generees' => 0]; $code = Store::tenantCode();
        $ck = 'DAY_' . $code . '_' . $today;
        if (!Cache::get($ck)) { $out['generees'] = Seances::generateAll(); Billing::sync([]); Cache::put($ck, '1', 21600); }
        $rk = 'REL_' . $code . '_' . $today;
        if ($hm >= '08:00' && !Cache::get($rk)) {
            $out['relances'] = Billing::relances(); Cache::put($rk, '1', 21600); $lic = Tenants::licenceAlerte();
            if ($lic) self::toUsers(array_values(array_map(fn($u) => $u['id'], array_filter(Users::list(), fn($u) => $u['role'] === 'admin' && $u['actif'] === '1'))), 'licence', ['j' => $lic['jours']], ['cle' => 'lic_' . $today]);
        }
        $bk = 'BIL_' . $code . '_' . $today;
        if ($hm >= '19:00' && !Cache::get($bk)) {
            Cache::put($bk, '1', 21600); $adm = null; foreach (Users::list() as $u) if ($u['role'] === 'admin' && $u['actif'] === '1') { $adm = $u; break; }
            if ($adm) { $j = Accounting::journal($adm, $today); if ($j['nb_encaisse'] || $j['sorties'] || $j['annules']) $out['bilan'] = self::toStaff('compta', 'bilan_jour', ['d' => $today, 'e' => $j['encaisse'], 'n' => $j['nb_encaisse'], 's' => $j['sorties'], 'r' => $j['solde'], 'qui' => implode(', ', array_map(fn($x) => $x['nom'] . ' ' . self::M($x['total']), $j['par_encaisseur']))], ['cle' => 'bilan_' . $today]); }
        }
        $groupsById = []; foreach (Groups::list() as $g) $groupsById[$g['id']] = $g; $salles = []; foreach (Store::readTable('Salles') as $s) $salles[$s['id']] = $s['nom'];
        if ($p['rappel_veille'] === '1' && $hm >= '18:00') foreach (self::seancesFor(Dates::addDays($today, 1)) as $s) { $g = $groupsById[$s['groupe_id']] ?? null; if ($g) $out['rappels'] += self::toUsers(self::groupAudience($s['groupe_id'], true), 'rappel_veille', ['g' => $g['nom'], 'h' => $s['debut'], 's' => $salles[$s['salle_id']] ?? ''], ['cle' => 'veille_' . $s['id']]); }
        if ($p['rappel_1h'] === '1') { $nm = Dates::minutes($hm); foreach (self::seancesFor($today) as $s) { $d = Dates::minutes($s['debut']) - $nm; if ($d > 20 && $d <= 75) { $g = $groupsById[$s['groupe_id']] ?? null; if ($g) $out['rappels'] += self::toUsers(self::groupAudience($s['groupe_id'], true), 'rappel_1h', ['g' => $g['nom'], 'h' => $s['debut'], 's' => $salles[$s['salle_id']] ?? ''], ['cle' => 'h1_' . $s['id']]); } } }
        return $out;
    }
}
