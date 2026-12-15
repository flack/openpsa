<?php
/**
 * @package org.openpsa.calendar
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

/**
 * Eventmember conflict manager
 *
 * @package org.openpsa.calendar
 */
class org_openpsa_calendar_conflictmanager
{
    /**
     * busy eventmembers
     */
    public array $busy_members = [];

    /**
     * busy event resources
     */
    public array $busy_resources = [];

    private org_openpsa_calendar_event_dba $_event;

    private array $processed = [];

    public function __construct(org_openpsa_calendar_event_dba $event)
    {
        $this->_event = $event;
    }

    private function _add_event_constraints(midcom_core_querybuilder $qb, string $fieldname)
    {
        $qb->add_constraint($fieldname . '.busy', '<>', false);
        $qb->add_constraint($fieldname . '.cancelled', '<>', true);
        if ($this->_event->id) {
            $qb->add_constraint($fieldname . '.id', '<>', $this->_event->id);
        }
        // Occurrences of the same series don't conflict with each other
        if ($master_id = $this->get_master_id()) {
            $qb->add_constraint($fieldname . '.id', '<>', $master_id);
            $qb->add_constraint($fieldname . '.up', '<>', $master_id);
        }
        //Target event starts or ends inside this event's window or starts before and ends after
        $qb->add_constraint($fieldname . '.start', '<=', $this->_event->end);
        $qb->add_constraint($fieldname . '.end', '>=', $this->_event->start);
    }

    private function get_master_id() : int
    {
        if ($this->_event->is_occurrence()) {
            return $this->_event->up;
        }
        if ($this->_event->id && $this->_event->is_master()) {
            return $this->_event->id;
        }
        return 0;
    }

    /**
     * Check for potential busy conflicts to allow more graceful handling of those conditions
     *
     * Also allows normal events to "rob" resources from tentative ones.
     * NOTE: return false for *no* (or resolved automatically) conflicts and true for unresolvable conflicts
     */
    public function run(bool $rob_tentative = false) : bool
    {
        // Results of a previous run don't carry over
        $this->processed = [];
        $this->busy_members = [];
        $this->busy_resources = [];
        //If we're not busy it's not worth checking
        if (!$this->_event->busy) {
            debug_add('we allow overlapping, so there is no point in checking others');
            return true;
        }
        if ($this->_event->cancelled) {
            debug_add('event is cancelled, so it does not block anyone');
            return true;
        }
        //If this event is tentative always disallow robbing resources from other tentative events
        if ($this->_event->tentative) {
            $rob_tentative = false;
        }
        //We need sudo to see busys in events we normally don't see and to rob resources from tentative events
        midcom::get()->auth->request_sudo('org.openpsa.calendar');

        //Storage for events that have been modified due the course of this method
        $modified_events = [];

        foreach ($this->_load_participants() as $member) {
            $this->_process_participant($member, $modified_events, $rob_tentative);
        }

        foreach ($this->_load_resources() as $resource) {
            $this->_process_resource($resource, $modified_events, $rob_tentative);
        }
        // TODO: Shared tasks need a separate check (different member object)

        if (   !empty($this->busy_members)
            || !empty($this->busy_resources)) {
            //Unresolved conflicts (note return value is for conflicts not lack of them)
            midcom::get()->auth->drop_sudo();
            debug_add(count($this->busy_members) . ' unresolvable conflicts found');
            midcom_connection::set_error(MGD_ERR_ERROR);
            return false;
        }

        foreach ($modified_events as $event) {
            //These events have been robbed of (some of) their resources
            $creator = midcom_db_person::get_cached($event->metadata->creator);
            $other_participants = array_diff_key($event->participants, [$creator->id => true]);
            if (empty($other_participants) && empty($event->resources)) {
                /* If modified event has no-one or only creator as participant and no resources
                   then delete it (as it's unlikely the stub event is useful anymore) */
                debug_add("event {$event->title} (#{$event->id}) has been robbed of all of its resources, calling delete");
                //TODO: take notifications and repeats into account
                $event->delete();
            } else {
                //Otherwise just commit the changes
                //TODO: take notifications and repeats into account
                debug_add("event {$event->title} (#{$event->id}) has been robbed of some its resources, calling update");
                $event->update();
            }
        }

        midcom::get()->auth->drop_sudo();
        //No conflicts found or they could be automatically resolved
        return true;
    }

    private function _load_participants() : array
    {
        if (!empty($this->_event->participants)) {
            //We attack this "backwards" in the sense that in the end we need the events but this is faster way to filter them
            $qb = org_openpsa_calendar_event_member_dba::new_query_builder();
            $this->_add_event_constraints($qb, 'eid');
            //Shared eventmembers
            $qb->add_constraint('uid', 'IN', array_keys($this->_event->participants));
            return $qb->execute();
        }
        return [];
    }

    private function _load_resources() : array
    {
        if (!empty($this->_event->resources)) {
            $qb = org_openpsa_calendar_event_resource_dba::new_query_builder();
            $this->_add_event_constraints($qb, 'event');
            $qb->add_constraint('resource', 'IN', array_keys($this->_event->resources));
            return $qb->execute();
        }
        return [];
    }

    private function _process_resource(org_openpsa_calendar_event_resource_dba $member, array &$modified_events, bool $rob_tentative)
    {
        if ($this->is_processed('resources', $member->event, $member->resource)) {
            return;
        }

        if (array_key_exists($member->event, $modified_events)) {
            $event =& $modified_events[$member->event];
            $set_as_modified = false;
        } else {
            try {
                $event = new org_openpsa_calendar_event_dba($member->event);
                $set_as_modified = true;
            } catch (midcom_error) {
                debug_add("event_resource #{$member->id} links to bogus event #{$member->event}, skipping and removing", MIDCOM_LOG_WARN);
                $member->delete();
                return;
            }
        }
        debug_add("overlap found in event {$event->title} (#{$event->id})");

        if (   $event->tentative
            && $rob_tentative) {
            debug_add('event is tentative, robbing resources');
            $event->resources = array_diff_key($event->resources, $this->_event->resources);
            if ($set_as_modified) {
                $modified_events[$event->id] = $event;
            }
        } else {
            $this->flag_busy('resources', $member->resource, $event);
        }
    }

    private function _process_participant(org_openpsa_calendar_event_member_dba $member, array &$modified_events, bool $rob_tentative)
    {
        if ($this->is_processed('participants', $member->eid, $member->uid)) {
            return;
        }

        try {
            $event = new org_openpsa_calendar_event_dba($member->eid);
        } catch (midcom_error) {
            debug_add("eventmember #{$member->id} links to bogus event #{$member->eid}, skipping and removing", MIDCOM_LOG_WARN);
            $member->delete();
            return;
        }
        debug_add("overlap found in event {$event->title} (#{$event->id})");

        if (   $event->tentative
            && $rob_tentative) {
            debug_add('event is tentative, robbing participants');
            $event->participants = array_diff_key($event->participants, $this->_event->participants);
            $modified_events[$event->id] = $event;
        } else {
            $this->flag_busy('members', $member->uid, $event);
        }
    }

    private function flag_busy(string $type, int $id, org_openpsa_calendar_event_dba $event)
    {
        $field = 'busy_' . $type;
        //for mapping
        $this->{$field}[$id] ??= [];
        //PONDER: The display end might have issues with event guid that they cannot see without sudo...
        $this->{$field}[$id][] = $event;
    }

    private function is_processed(string $type, int $eid, int $id) : bool
    {
        $cache_key = $type . '::' . $eid . '::' . $id;

        if (!empty($this->processed[$cache_key])) {
            return true;
        }
        $this->processed[$cache_key] = true;
        return false;
    }
}
