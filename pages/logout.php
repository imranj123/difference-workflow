<?php
if (is_post()) { check_csrf(); logout(); }
redirect(url('login'));
