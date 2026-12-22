<?php
session_start();
unset($_SESSION['student_enrollment_id'], $_SESSION['student_code']);
header('Location: ../student');
exit;
