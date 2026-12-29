<?php

// Values printed on the leaving certificate. Change them in .env, no code needed:
//   SCHOOL_NAME="MASJID AL-AMEEN ACADEMY"
//   SCHOOL_PRINCIPAL="MUNA H. JEIZAN"
return [
    'name' => env('SCHOOL_NAME', 'MASJID AL-AMEEN ACADEMY'),
    'principal' => env('SCHOOL_PRINCIPAL', 'MUNA H. JEIZAN'),
    'leaving_course' => env('SCHOOL_LEAVING_COURSE', 'JUNIOR SCHOOL'),
];
