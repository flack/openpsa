<?php
/**
 * @copyright CONTENT CONTROL GmbH, http://www.contentcontrol-berlin.de
 */

namespace midcom\datamanager\extension\transformer;

/**
 * Image transformer
 *
 * This handles multiple attachments because of filter chains and such
 */
class imageTransformer extends attachmentTransformer
{
    public function transform(mixed $input) : mixed
    {
        if ($input === null) {
            return [];
        }
        $result = ['objects' => []];

        foreach ($input as $key => $value) {
            if (in_array($key, ['delete', 'description', 'title', 'score'])) {
                $result[$key] = $value;
            } elseif ($value !== null) {
                $result['objects'][$key] = parent::transform($value);
                if ($key === 'file') {
                    $result['identifier'] = $result['objects'][$key]['identifier'];
                }
                if ($key === 'main') {
                    if (!empty($this->config['show_title'])) {
                        $result['title'] = $result['objects'][$key]['title'];
                    }
                    if (!empty($this->config['show_description'])) {
                        $result['description'] = $result['objects'][$key]['description'];
                    }
                }
            }
        }
        return $result;
    }

    public function reverseTransform(mixed $array) : mixed
    {
        if (empty($array)) {
            return null;
        }

        $result = [];
        if (   !empty($array['file'])
            || !empty($array['identifier']) && str_starts_with($array['identifier'], 'tmpfile-')) {
            // this can be null e.g. if the upload failed because of size limits
            if ($file = parent::reverseTransform($array)) {
                $result['file'] = $file;
            }
        }
        if (!isset($result['file']) && !empty($array['objects'])) {
            foreach ($array['objects'] as $key => $value) {
                if (array_key_exists('score', $array)) {
                    $value['score'] = $array['score'];
                }
                $result[$key] = parent::reverseTransform($value);
            }
        }
        if (!empty($array['delete'])) {
            $result['delete'] = $array['delete'];
        }
        if (!empty($this->config['show_description'])) {
            $result['description'] = $array['description'];
        }
        if (!empty($this->config['show_title'])) {
            $result['title'] = $array['title'];
        }
        if (!empty($this->config['sortable'])) {
            $result['score'] = $array['score'];
        }
        return $result;
    }
}
