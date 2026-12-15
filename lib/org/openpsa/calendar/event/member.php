<?php
/**
 * @package org.openpsa.calendar
 * @author Nemein Oy, http://www.nemein.com/
 * @copyright Nemein Oy, http://www.nemein.com/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

use Doctrine\ORM\Query\Expr\Join;

/**
 * MidCOM wants this class present and QB etc use this, so keep logic here
 *
 * @property string $extra
 * @property integer $uid
 * @property integer $eid
 * @property integer $hoursReported
 * @package org.openpsa.calendar
 */
class org_openpsa_calendar_event_member_dba extends midcom_core_dbaobject
{
    public string $__midcom_class_name__ = __CLASS__;
    public string $__mgdschema_class_name__ = 'org_openpsa_eventmember';

    public bool $_use_rcs = false;

    public bool $notify_person = true;

    /**
     * Copy changes on a recurring event's master to its occurrences
     */
    public bool $sync_series = true;

    public function _on_created()
    {
        if ($this->notify_person) {
            $this->notify('add');
        }
        $this->sync_series();
    }

    public function _on_updating() : bool
    {
        if ($this->notify_person) {
            $this->notify('update');
        }
        return true;
    }

    public function _on_deleted()
    {
        if ($this->notify_person) {
            $this->notify('remove');
        }
        $this->sync_series();
    }

    /**
     * The master's members are the series' list, so they are copied to the occurrences
     */
    private function sync_series()
    {
        if (!$this->sync_series) {
            return;
        }
        midcom::get()->auth->request_sudo('org.openpsa.calendar');
        try {
            $event = new org_openpsa_calendar_event_dba($this->eid);
            if ($event->is_master()) {
                (new org_openpsa_calendar_recurrence)->sync($event);
            }
        } catch (midcom_error $e) {
            $e->log();
        }
        midcom::get()->auth->drop_sudo();
    }

    public function get_label() : string
    {
        $person = new midcom_db_person($this->uid);
        $event = new org_openpsa_calendar_event_dba($this->eid);
        return sprintf(midcom::get()->i18n->get_string('%s in %s', 'midcom'), $person->name, $event->title);
    }

    public function notify(string $type, ?org_openpsa_calendar_event_dba $event = null, string $nl = "\n")
    {
        $recipient = $this->get_person_obj();

        if (!$recipient) {
            debug_add('recipient could not be gotten, aborting', MIDCOM_LOG_WARN);
            return false;
        }

        $event ??= new org_openpsa_calendar_event_dba($this->eid);

        if (    $recipient->id == midcom_connection::get_user()
             && !$event->send_notify_me) {
            //Do not send notification to current user
            debug_add('event->send_notify_me is false and recipient is current user, aborting notify');
            return false;
        }

        $l10n = midcom::get()->i18n->get_l10n('org.openpsa.calendar');
        $message = [];
        $timeframe = $l10n->get_formatter()->timeframe($event->start, $event->end);
        $action = 'org.openpsa.calendar:event_' . $type;

        switch ($type) {
            //Event information was updated
            case 'update':
                //PONDER: This in theory should have the old event title
                if ($event->is_occurrence()) {
                    $message['title'] = sprintf($l10n->get('event "%s" on %s was updated'), $event->title, $this->get_occurrence_date($event, $l10n));
                } else {
                    $message['title'] = sprintf($l10n->get('event "%s" was updated'), $event->title);
                }
                $message['abstract'] = sprintf($l10n->get('event "%s" (%s) was updated'), $event->title, $timeframe);
                $message['content'] = sprintf($l10n->get('event "%s" was modified, updated information below.') . "{$nl}{$nl}", $event->title);
                $message['content'] .= $event->details_text($nl);
                break;
                //Participant was added to the event
            case 'add':
                $message['title'] = sprintf($l10n->get('you have been added to event "%s"'), $event->title);
                $message['abstract'] = sprintf($l10n->get('you have been added to event "%s" (%s)'), $event->title, $timeframe);
                $message['content'] = sprintf($l10n->get('you have been added to event "%s" participants list, event information below.') . "{$nl}{$nl}", $event->title);
                $message['content'] .= $event->details_text($nl);
                break;
                //Participant was removed from event
            case 'remove':
                $message['title'] = sprintf($l10n->get('you have been removed from event "%s"'), $event->title);
                $message['abstract'] = sprintf($l10n->get('you have been removed from event "%s" (%s)'), $event->title, $timeframe);
                $message['content'] = sprintf($l10n->get('you have been removed from event "%s" (%s) participants list.'), $event->title, $timeframe);
                break;
                //Event was cancelled (=deleted)
            case 'cancel':
                if ($event->is_occurrence()) {
                    $message['title'] = sprintf($l10n->get('event "%s" on %s was cancelled'), $event->title, $this->get_occurrence_date($event, $l10n));
                } else {
                    $message['title'] = sprintf($l10n->get('event "%s" was cancelled'), $event->title);
                }
                $message['abstract'] = sprintf($l10n->get('event "%s" (%s) was cancelled'), $event->title, $timeframe);
                $message['content'] = sprintf($l10n->get('event "%s" (%s) was cancelled.'), $event->title, $timeframe);
                break;
            default:
                debug_add("action '{$type}' is invalid, aborting notification", MIDCOM_LOG_ERROR);
                return false;
        }

        if (in_array($type, ['cancel', 'remove'])) {
            // TODO: Create iCal export with correct delete commands
        } else {
            $encoder = new org_openpsa_calendar_vcal;
            $encoder->add_event($event);
            $message['attachments'] = [
                [
                    'name' => midcom_helper_misc::urlize(sprintf('%s on %s', $event->title, date('Ymd_Hi', $event->start))) . '.ics',
                    'mimetype' => 'text/calendar',
                    'content' => (string) $encoder,
                ],
            ];
        }

        return org_openpsa_notifications::notify($action, $recipient->guid, $message);
    }

    /**
     * The occurrence's original date, which identifies it within the series even if it was moved
     */
    private function get_occurrence_date(org_openpsa_calendar_event_dba $event, midcom_services_i18n_l10n $l10n) : string
    {
        return $l10n->get_formatter()->date($event->recurrenceId ?: $event->start);
    }

    /**
     * Returns the person this member points to if that person can be used for notifications
     */
    private function get_person_obj() : ?midcom_db_person
    {
        try {
            $person = midcom_db_person::get_cached($this->uid);

            //We need to have an email which to send to so if no email no point
            if (empty($person->email)) {
                debug_add('person #' . $person->id . 'has no email address, aborting');
                return null;
            }
        } catch (midcom_error) {
            return null;
        }

        return $person;
    }

    /**
     * Find amount (seconds) of free
     * time for person between start and end
     */
    public static function find_free_times($amount, midcom_db_person $person, $start, $end) : array
    {
        // Get current events for person
        $qb = org_openpsa_calendar_event_dba::new_query_builder();
        $qb->get_doctrine()
            ->leftJoin('org_openpsa_eventmember', 'm', Join::WITH, 'm.eid = c.id')
            ->where('m.uid = :person')
            ->setParameter('person', $person->id);

        // All events that somehow overlap the given time.
        $qb->add_constraint('start', '<=', $end);
        $qb->add_constraint('cancelled', '<>', true);
        $qb->add_constraint('end', '>=', $start);
        $qb->add_order('start', 'ASC');
        $qb->add_order('end', 'ASC');

        $events_by_date = [];
        foreach ($qb->execute() as $event) {
            $ymd = date('Ymd', $event->start);
            $events_by_date[$ymd] ??= [];
            $events_by_date[$ymd][] = $event;
        }

        $slots = [];
        $stamp = strtotime('today', $start) + 1;
        while ($stamp <= $end) {
            // TODO: get from person's data based on event's weekday
            // PONDER: What to do with persons that do not have this data defined ??
            $workday_starts = 8;
            $workday_ends = 16;
            $workday_starts_ts = ($workday_starts * 3600) + $stamp;
            $workday_ends_ts = ($workday_ends * 3600) + $stamp;
            $ymd = date('Ymd', $stamp);

            $last_end_time = $workday_starts_ts;
            $last_event = null;

            if (isset($events_by_date[$ymd])) {
                foreach ($events_by_date[$ymd] as $event) {
                    if (   $event->end <= $workday_starts_ts
                        || $event->start >= $workday_ends_ts) {
                        // We need not consider this event, it is outside the defined workday
                        continue;
                    }
                    debug_add("checking event #{$event->id} ({$event->title})");
                    if ($event->start >= $workday_starts_ts) {
                        $diff = $event->start - $last_end_time;
                        if ($diff >= $amount) {
                            // slot found
                            $slots[] = self::_create_slot($last_end_time, $event->start, $last_event, $event);
                        }
                    }
                    $last_end_time = max($last_end_time, $event->end);
                    $last_event = $event;
                }
            }
            // End of day slot
            if (   $last_end_time < $workday_ends_ts
                && (($workday_ends_ts - $last_end_time) >= $amount)) {
                $slots[] = self::_create_slot($last_end_time, $workday_ends_ts, $last_event);
            }

            $stamp = strtotime('tomorrow', $stamp) + 1;
        }

        return $slots;
    }

    private static function _create_slot(int $start, int $end, ?org_openpsa_calendar_event_dba $previous, ?org_openpsa_calendar_event_dba $next = null) : array
    {
        return [
            'start' => $start,
            'end' => $end,
            'previous' => $previous,
            'next' => $next,
        ];
    }
}
