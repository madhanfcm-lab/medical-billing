<?php

// Phase 7: GST reports. Admin only for now (the admin role always gets every permission); grant to other roles from here if a clinic needs it.
return [
    'permissions' => ['gst.view', 'gst.export'],
    'roles' => [],
];
