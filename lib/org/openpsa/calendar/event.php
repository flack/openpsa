<?php
/**
 * @package org.openpsa.calendar
 * @author Nemein Oy, http://www.nemein.com/
 * @copyright Nemein Oy, http://www.nemein.com/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

/**
 * MidCOM wrapper for org_openpsa_event with various helper functions
 * refactored from OpenPSA 1.x calendar
 *
 * @todo Figure out a good way to always use UTC for internal time storage
 * @property integer $start
 * @property integer $end
 * @property string $title
 * @property string $description
 * @property integer $type
 * @property string $extra
 * @property boolean $busy
 * @property boolean $cancelled Cancelled events stay in the calendar, but don't block anyone (STATUS:CANCELLED in iCal)
 * @property integer $up
 * @property string $location
 * @property boolean $tentative
 * @property string $externalGuid
 * @property string $vCalSerialized
 * @property string $caldavUri
 * @property integer $orgOpenpsaAccesstype
 * @property string $recurrence iCal RRULE/RDATE/EXDATE lines (master of a recurring event only)
 * @property string $timezone TZID the recurrence is expanded in (master only)
 * @property integer $recurrenceId Original start of the occurrence (on the master: the series' anchor)
 * @property boolean $recurrenceDetached Occurrence was edited on its own
 * @property integer $recurrenceUntil End of the last occurrence, 0 if the series doesn't end (master only)
 * @property integer $materializedUntil Occurrences have been generated up to here (master only)
 * @package org.openpsa.calendar
 */
class org_openpsa_calendar_event_dba extends midcom_core_dbaobject
{
    public string $__midcom_class_name__ = __CLASS__;
    public string $__mgdschema_class_name__ = 'org_openpsa_event';

    /**
     * list of participants
     *
     * (stored as eventmembers, referenced here for easier access)
     */
    public array $participants = [];

    /**
     * like $participants but for resources.
     */
    public array $resources = [];

    /**
     * vCalendar (or similar external source) GUID for this event
     *
     * (for vCalendar imports)
     */
    private string $old_externalGuid = '';

    /**
     * Send notifications to participants of the event
     */
    var bool $send_notify = true;

    /**
     * Send notification also to current user
     */
    public bool $send_notify_me = false;

    /**
     * Used to work around DM creation features to get correct notification type out
     */
    var bool $notify_force_add = false;

    /**
     * What participants are told about in update notifications, as of the last load or update
     */
    private array $notify_values = [];

    public bool $search_relatedtos = true;
    public bool $ignorebusy_em = false;
    public bool $rob_tentative = false;

    /**
     * Bring the occurrences in line after saving a recurring event's master
     */
    public bool $sync_recurrence = true;

    /**
     * Whether this is the master of a recurring event
     */
    public function is_master() : bool
    {
        return !empty($this->recurrence) && !$this->is_occurrence();
    }

    /**
     * Whether this is an occurrence of a recurring event (other than the first one, which is the master)
     */
    public function is_occurrence() : bool
    {
        if (!$this->up) {
            return false;
        }
        return $this->up != org_openpsa_calendar_interface::find_root_event()->id;
    }

    public function is_recurring() : bool
    {
        return $this->is_master() || $this->is_occurrence();
    }

    /**
     * Returns the master of a recurring event (or the event itself if it isn't an occurrence)
     */
    public function get_master() : self
    {
        if ($this->is_occurrence()) {
            return self::get_cached($this->up);
        }
        return $this;
    }

    /**
     * Restricts the query to events in the calendar (single events, masters and occurrences of recurring events)
     *
     * Occurrences are children of their master, so they are two levels below the root event
     *
     * @param string $field The field linking to the event, empty if the query is for events
     */
    public static function add_calendar_constraint(midcom_core_query $query, string $field = '')
    {
        $prefix = $field === '' ? '' : $field . '.';
        $root_id = org_openpsa_calendar_interface::find_root_event()->id;
        $query->begin_group('OR');
            $query->add_constraint($prefix . 'up', '=', $root_id);
            $query->add_constraint($prefix . 'up.up', '=', $root_id);
        $query->end_group();
    }

    public function get_label() : string
    {
        if ($this->start == 0) {
            return $this->title;
        }
        $formatter = midcom::get()->i18n->get_l10n()->get_formatter();
        return $formatter->date($this->start) . " {$this->title}";
    }

    public function _on_loaded()
    {
        $l10n = midcom::get()->i18n->get_l10n('org.openpsa.calendar');

        // Preserve vCal GUIDs once set
        $this->old_externalGuid = $this->externalGuid;

        // Hide details if we're not allowed to see them
        if (!$this->can_do('org.openpsa.calendar:read')) {
            $keep = ['metadata', 'id', 'guid', 'start', 'end', 'orgOpenpsaAccesstype'];
            $hide = array_diff($this->get_properties(), $keep);
            foreach ($hide as $key) {
                $this->$key = null;
            }
            $this->title = $l10n->get('private event');
        }
        // Check for empty title
        if (!$this->title) {
            $this->title = $l10n->get('untitled');
        }

        // Populate resources and participants list
        $this->_get_em();
        $this->notify_values = $this->get_notify_values();
    }

    /**
     * The values shown in update notifications (see details_text())
     */
    private function get_notify_values() : array
    {
        $participants = array_keys($this->participants);
        $resources = array_keys($this->resources);
        sort($participants);
        sort($resources);
        return [
            'title' => (string) $this->title,
            'location' => (string) $this->location,
            'start' => (int) $this->start,
            'end' => (int) $this->end,
            'description' => (string) $this->description,
            'participants' => $participants,
            'resources' => $resources,
            'cancelled' => (bool) $this->cancelled,
        ];
    }

    /**
     * Preparations related to all save operations (=create/update)
     */
    private function _prepare_save() : bool
    {
        // Make sure we have accessType
        if (!$this->orgOpenpsaAccesstype) {
            $this->orgOpenpsaAccesstype = org_openpsa_core_acl::ACCESS_PUBLIC;
        }

        // Make sure we can actually reserve the resources we need
        $resources = array_keys($this->resources);
        $checker = new org_openpsa_calendar_event_resource_dba;
        foreach ($resources as $id) {
            $checker->resource = $id;
            if (!$checker->verify_can_reserve()) {
                debug_add("Cannot reserve resource #{$id}, returning false", MIDCOM_LOG_ERROR);
                midcom_connection::set_error(MGD_ERR_ACCESS_DENIED);
                return false;
            }
        }

        //Check up
        if (   !$this->up
            && $this->title != '__org_openpsa_calendar') {
            $root_event = org_openpsa_calendar_interface::find_root_event();
            $this->up = $root_event->id;
        }

        //check for busy participants/resources
        if (!$this->ignorebusy_em) {
            $conflictmanager = new org_openpsa_calendar_conflictmanager($this);
            if (!$conflictmanager->run($this->rob_tentative)) {
                debug_add("Unresolved resource conflicts, aborting", MIDCOM_LOG_WARN);
                return false;
            }
        }

        //Preserve vCal GUIDs once set
        if ($this->old_externalGuid) {
            $this->externalGuid = $this->old_externalGuid;
        }

        if (!$this->_check_timerange()) {
            return false;
        }
        if ($this->is_master()) {
            return $this->prepare_recurrence();
        }
        return true;
    }

    private function prepare_recurrence() : bool
    {
        $this->timezone = org_openpsa_calendar_recurrence::get_timezone($this)->getName();
        if (!$this->recurrenceDetached || !$this->recurrenceId) {
            // The series' anchor moves along with the master, unless the first occurrence was edited on its own
            $this->recurrenceId = $this->start;
        }
        try {
            $this->recurrenceUntil = (new org_openpsa_calendar_recurrence)->get_until($this);
        } catch (Exception $e) {
            debug_add('Invalid recurrence: ' . $e->getMessage(), MIDCOM_LOG_WARN);
            midcom_connection::set_error(MGD_ERR_RANGE);
            return false;
        }
        if (!$this->materializedUntil) {
            $this->materializedUntil = org_openpsa_calendar_recurrence::get_horizon();
        }
        return true;
    }

    private function _check_timerange() : bool
    {
        if (   !$this->start
            || !$this->end) {
            debug_add('Event must have start and end timestamps');
            midcom_connection::set_error(MGD_ERR_RANGE);
            return false;
        }

        /*
         * Force start and end seconds to 1 and 0 respectively
         * (to avoid stupid one second overlaps)
         */
        $this->start -= ($this->start % 60) - 1;
        $this->end -= $this->end % 60;

        if ($this->end < $this->start) {
            debug_add('Event cannot end before it starts, aborting');
            midcom_connection::set_error(MGD_ERR_RANGE);
            return false;
        }

        return true;
    }

    public function _on_creating() : bool
    {
        return $this->_prepare_save();
    }

    public function _on_created()
    {
        $this->notify_values = $this->get_notify_values();

        if ($this->sync_recurrence && $this->is_master()) {
            (new org_openpsa_calendar_recurrence)->sync($this);
        }

        // Occurrences use the master's links
        if ($this->search_relatedtos && !$this->is_occurrence()) {
            //TODO: add check for failed additions
            (new org_openpsa_relatedto_finder_event($this))->process();
        }
    }

    public function _on_updating() : bool
    {
        return $this->_prepare_save();
    }

    public function _on_updated()
    {
        $this->_get_em();
        $notify_values = $this->get_notify_values();
        $changed = $notify_values !== $this->notify_values;
        $was_cancelled = $this->notify_values['cancelled'] ?? false;
        $this->notify_values = $notify_values;

        if (   $this->send_notify
            && ($changed || $this->notify_force_add)) {
            $message_type = 'update';
            if ($this->notify_force_add) {
                $message_type = 'add';
            } elseif ($this->cancelled && !$was_cancelled) {
                $message_type = 'cancel';
            }

            foreach ($this->_get_participants() as $res_object) {
                debug_add("Notifying participant #{$res_object->id}");
                $res_object->notify($message_type, $this);
            }

            foreach ($this->_get_resources() as $res_object) {
                debug_add("Notifying resource #{$res_object->id}");
                $res_object->notify($message_type, $this);
            }
        }

        $this->set_privileges();

        if ($this->sync_recurrence && $this->is_master()) {
            (new org_openpsa_calendar_recurrence)->sync($this);
        }

        if ($this->search_relatedtos && !$this->is_occurrence()) {
            (new org_openpsa_relatedto_finder_event($this))->process();
        }
    }

    /**
     * Occurrences inherit their privileges from the master. Those edited on their own
     * only get privileges for participants who aren't on the master
     */
    private function set_privileges()
    {
        $participants = array_keys($this->participants);
        if ($this->is_occurrence()) {
            if (!$this->recurrenceDetached) {
                return;
            }
            $mc = org_openpsa_calendar_event_member_dba::new_collector('eid', $this->up);
            $participants = array_diff($participants, $mc->get_values('uid'));
        }

        foreach ($participants as $person_id) {
            $user = midcom::get()->auth->get_user($person_id);

            // All participants can read and update
            $this->set_privilege('org.openpsa.calendar:read', $user->id, MIDCOM_PRIVILEGE_ALLOW);
            $this->set_privilege('midgard:read', $user->id, MIDCOM_PRIVILEGE_ALLOW);
            $this->set_privilege('midgard:update', $user->id, MIDCOM_PRIVILEGE_ALLOW);
            $this->set_privilege('midgard:delete', $user->id, MIDCOM_PRIVILEGE_ALLOW);
            $this->set_privilege('midgard:create', $user->id, MIDCOM_PRIVILEGE_ALLOW);
            $this->set_privilege('midgard:privileges', $user->id, MIDCOM_PRIVILEGE_ALLOW);
        }

        if ($this->is_occurrence()) {
            return;
        }
        if ($this->orgOpenpsaAccesstype == org_openpsa_core_acl::ACCESS_PRIVATE) {
            $this->set_privilege('org.openpsa.calendar:read', 'EVERYONE', MIDCOM_PRIVILEGE_DENY);
        } else {
            $this->set_privilege('org.openpsa.calendar:read', 'EVERYONE', MIDCOM_PRIVILEGE_ALLOW);
        }
    }

    /**
     * @return org_openpsa_calendar_event_member_dba[]
     */
    private function _get_participants() : array
    {
        $qb = org_openpsa_calendar_event_member_dba::new_query_builder();
        $qb->add_constraint('eid', '=', $this->id);
        return $qb->execute_unchecked();
    }

    /**
     * @return org_openpsa_calendar_event_resource_dba[]
     */
    private function _get_resources() : array
    {
        $qb = org_openpsa_calendar_event_resource_dba::new_query_builder();
        $qb->add_constraint('event', '=', $this->id);
        return $qb->execute_unchecked();
    }

    public function _on_deleting() : bool
    {
        if (   $this->up
            && !$this->is_occurrence()
            && !(new org_openpsa_calendar_recurrence)->delete_occurrences($this)) {
            return false;
        }

        //Remove participants
        midcom::get()->auth->request_sudo('org.openpsa.calendar');
        foreach ($this->_get_participants() as $obj) {
            if ($this->send_notify) {
                $obj->notify('cancel', $this);
            }
            $obj->notify_person = false;
            $obj->sync_series = false;
            $obj->delete();
        }

        //Remove resources
        foreach ($this->_get_resources() as $obj) {
            if ($this->send_notify) {
                $obj->notify('cancel', $this);
            }
            $obj->sync_series = false;
            $obj->delete();
        }

        //Remove event parameters
        midcom::get()->auth->drop_sudo();

        return parent::_on_deleting();
    }

    /**
     * Fills $this->participants and $this->resources
     */
    private function _get_em()
    {
        if (!$this->id) {
            return;
        }

        // Participants
        $mc = org_openpsa_calendar_event_member_dba::new_collector('eid', $this->id);
        $this->participants = array_fill_keys($mc->get_values('uid'), true);
        // Resources
        $mc2 = org_openpsa_calendar_event_resource_dba::new_collector('event', $this->id);
        $this->resources = array_fill_keys($mc2->get_values('resource'), true);
    }

    /**
     * Returns a string describing the event and its participants
     */
    public function details_text(string $nl) : string
    {
        $l10n = midcom::get()->i18n->get_l10n('org.openpsa.calendar');
        $details = [
            $l10n->get('location') => $this->location,
            $l10n->get('time') => $l10n->get_formatter()->timeframe($this->start, $this->end),
            $l10n->get('recurrence') => $this->describe_recurrence($l10n),
            $l10n->get('participants') => $this->implode_members($this->participants),
            $l10n->get('resources') => $this->implode_members($this->resources),
            //TODO: Tentative, overlaps, public
            midcom::get()->i18n->get_string('description', 'midcom') => $this->description
        ];
        $str = '';
        foreach ($details as $label => $value) {
            if (trim($value) !== '') {
                $str .= $label . ': ' . $value . $nl;
            }
        }
        return $str;
    }

    /**
     * Readable summary of the series' rule, empty if the event doesn't recur
     */
    private function describe_recurrence(midcom_services_i18n_l10n $l10n) : string
    {
        if (!$this->is_recurring()) {
            return '';
        }
        try {
            $master = $this->get_master();
        } catch (midcom_error $e) {
            $e->log();
            return '';
        }
        return (new org_openpsa_calendar_recurrence)->describe($master, $l10n);
    }

    /**
     * Returns a comma separated list of persons from array
     */
    private function implode_members(array $array) : string
    {
        $output = [];
        foreach (array_keys($array) as $pid) {
            $person = midcom_db_person::get_cached($pid);
            $output[] = $person->name;
        }
        return implode(', ', $output);
    }
}
