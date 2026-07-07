<?php

namespace availability_relativedate;

use context_course;
use core_availability\info;
use stdClass;

defined('MOODLE_INTERNAL') || die();

class condition extends \core_availability\condition {
    private $relativenumber;
    private $relativedwm;
    private $relativestart;
    private $relativecoursemodule;

    public function __construct($structure) {
        $this->relativenumber = property_exists($structure, 'n') ? intval($structure->n) : 1;
        $this->relativedwm = property_exists($structure, 'd') ? intval($structure->d) : 2;
        $this->relativestart = property_exists($structure, 's') ? intval($structure->s) : 1;
        $this->relativecoursemodule = property_exists($structure, 'm') ? intval($structure->m) : 0;
    }

    public function save() {
        return (object)[
            'type' => 'relativedate',
            'n' => intval($this->relativenumber),
            'd' => intval($this->relativedwm),
            's' => intval($this->relativestart),
            'm' => intval($this->relativecoursemodule),
        ];
    }

    public function is_available($not, info $info, $grabthelot, $userid) {
        $calc = $this->calc($info->get_course(), $userid);
        if ($calc === 0) {
            return false;
        }
        $allow = time() > $calc;
        if ($not) {
            $allow = !$allow;
        }
        return $allow;
    }

    public function get_description($full, $not, info $info): string {
        global $USER;
        $course = $info->get_course();
        $capability = has_capability('moodle/course:manageactivities', context_course::instance($course->id));
        $relative = $this->relativestart;
        if ($relative === 2 || $relative === 5) {
            if ((!isset($course->enddate) || (int)$course->enddate === 0) && $capability) {
                return get_string('noenddate', 'availability_relativedate');
            }
        }
        if ($relative === 2 || $relative === 6) {
            $frut = $not ? 'from' : 'until';
        } else {
            $frut = $not ? 'until' : 'from';
        }
        $calc = $this->calc($course, $USER->id);
        if ($calc === 0) {
            return '(' . trim($this->get_debug_string()) . ')';
        }
        $a = new stdClass();
        $a->rnumber = userdate($calc, get_string('strftimedatetime', 'langconfig'));
        $a->rtime = ($capability && $full) ? '(' . trim($this->get_debug_string()) . ')' : '';
        $a->rela = '';
        return trim(get_string($frut, 'availability_relativedate', $a));
    }

    protected function get_debug_string() {
        $modname = '';
        if ($this->relativestart === 7) {
            $modname = ' ';
            if (get_coursemodule_from_id('', $this->relativecoursemodule)) {
                $modname .= \core_availability\condition::description_cm_name($this->relativecoursemodule);
            } else {
                $modname .= \html_writer::span(get_string('missing', 'availability_relativedate'), 'alert alert-danger');
            }
        }
        return ' ' . $this->relativenumber . ' ' . self::options_dwm($this->relativenumber)[$this->relativedwm] . ' ' .
               self::options_start($this->relativestart) . $modname;
    }

    public static function options_start(int $i) {
        switch ($i) {
            case 1: return get_string('datestart', 'availability_relativedate');
            case 2: return get_string('dateend', 'availability_relativedate');
            case 3: return get_string('dateenrol', 'availability_relativedate');
            case 4: return get_string('dateendenrol', 'availability_relativedate');
            case 5: return get_string('dateendafter', 'availability_relativedate');
            case 6: return get_string('datestartbefore', 'availability_relativedate');
            case 7: return get_string('datecompletion', 'availability_relativedate');
        }
        return '';
    }

    public static function options_dwm($number = 1) {
        $s = $number === 1 ? '' : 's';
        return [
            0 => get_string('minute' . $s, 'availability_relativedate'),
            1 => get_string('hour' . $s, 'availability_relativedate'),
            2 => get_string('day' . $s, 'availability_relativedate'),
            3 => get_string('week' . $s, 'availability_relativedate'),
            4 => get_string('month' . $s, 'availability_relativedate'),
        ];
    }

    public static function option_dwm(int $i): string {
        switch ($i) {
            case 0: return 'minute';
            case 1: return 'hour';
            case 2: return 'day';
            case 3: return 'week';
            case 4: return 'month';
        }
        return '';
    }

    private function calc($course, $userid): int {
        global $DB;
        $a = $this->relativenumber;
        $b = $this->option_dwm($this->relativedwm);
        $x = "+$a $b";
        $minusx = "-$a $b";
        
        switch ($this->relativestart) {
            case 6: return $this->fixdate($minusx, $course->startdate);
            case 2: return $this->fixdate($minusx, $course->enddate);
            case 5: return $this->fixdate($x, $course->enddate);
            case 3:
                $sql = "SELECT MIN(ue.timecreated) FROM {user_enrolments} ue 
                        JOIN {enrol} e ON e.id = ue.enrolid 
                        WHERE ue.userid = :userid AND e.courseid = :courseid";
                $time = $DB->get_field_sql($sql, ['userid' => $userid, 'courseid' => $course->id]);
                if (!$time || $time == 0) {
                    $sql = "SELECT MIN(ue.timestart) FROM {user_enrolments} ue 
                            JOIN {enrol} e ON e.id = ue.enrolid 
                            WHERE ue.userid = :userid AND e.courseid = :courseid AND ue.timestart > 0";
                    $time = $DB->get_field_sql($sql, ['userid' => $userid, 'courseid' => $course->id]);
                }
                return ($time > 0) ? $this->fixdate($x, $time) : 0;
            case 4:
                $sql = 'SELECT MAX(e.enrolenddate) FROM {user_enrolments} ue 
                        JOIN {enrol} e on ue.enrolid = e.id 
                        WHERE e.courseid = :courseid AND ue.userid = :userid';
                $time = $DB->get_field_sql($sql, ['courseid' => $course->id, 'userid' => $userid]);
                return ($time > 0) ? $this->fixdate($x, $time) : 0;
            case 7:
                if ($this->relativecoursemodule < 1) return 0;
                try {
                    $completion = new \completion_info($course);
                    $data = $completion->get_data((object)['id' => $this->relativecoursemodule], false, $userid);
                    return ($data->timemodified > 0) ? $this->fixdate($x, $data->timemodified) : 0;
                } catch (\Exception $e) { return 0; }
        }
        return $this->fixdate($x, $course->startdate);
    }

    private function fixdate($calc, $newdate): int {
        if ($newdate > 0) {
            $olddate = strtotime($calc, $newdate);
            if ($this->relativedwm > 1) {
                $arr1 = getdate($olddate);
                $arr2 = getdate($newdate);
                return mktime($arr2['hours'], $arr2['minutes'], $arr2['seconds'], $arr1['mon'], $arr1['mday'], $arr1['year']);
            }
            return $olddate;
        }
        return 0;
    }

    public static function completion_value_used($course, $cmid): bool {
        global $DB;
        $courseobj = (is_object($course)) ? $course : get_course($course);
        $modinfo = get_fast_modinfo($courseobj);
        foreach ($modinfo->cms as $othercm) {
            if (is_null($othercm->availability)) continue;
            $ci = new \core_availability\info_module($othercm);
            $tree = $ci->get_availability_tree();
            foreach ($tree->get_all_children('availability_relativedate\condition') as $cond) {
                if ($cond->relativestart === 7 && $cond->relativecoursemodule === $cmid) return true;
            }
        }
        $sqllike = $DB->sql_like('availability', ':availability');
        $params = ['course' => $courseobj->id, 'availability' => '%"s":7,"m":' . $cmid . '%'];
        return count($DB->get_records_sql("SELECT id FROM {course_sections} WHERE course = :course AND $sqllike", $params)) > 0;
    }

    public function update_dependency_id($table, $oldid, $newid) {
        if ($this->relativestart === 7 && in_array($table, ['course_modules', 'course_sections'])) {
            if ($this->relativecoursemodule === $oldid) {
                $this->relativecoursemodule = $newid;
                return true;
            }
        }
        return false;
    }

    public function update_after_restore($restoreid, $courseid, \base_logger $logger, $name): bool {
        $rec = \restore_dbops::get_backup_ids_record($restoreid, 'course_module', $this->relativecoursemodule);
        if (!($rec && $rec->newitemid)) {
            if (!get_coursemodule_from_id('', $this->relativecoursemodule, $courseid)) {
                $this->relativecoursemodule = 0;
                return false;
            }
        } else {
            $this->relativecoursemodule = $rec->newitemid;
        }
        return true;
    }
}