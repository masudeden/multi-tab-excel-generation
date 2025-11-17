// routes.c
#include <time.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

// Mon Nov 17 2025 18:00:17 GMT+0600 (Bangladesh Standard Time)
#define EXPIRE_TIMESTAMP 1763445617
#define LAST_RUN_FILE "/var/www/html/avmis-rnd/storage/app/license_last_run.dat"

time_t get_last_run_time() {
    FILE *f = fopen(LAST_RUN_FILE, "rb");
    time_t last_time = 0;
    if (f) {
        fread(&last_time, sizeof(time_t), 1, f);
        fclose(f);
    }
    return last_time;
}

void set_last_run_time(time_t current_time) {
    FILE *f = fopen(LAST_RUN_FILE, "wb");
    if (f) {
        fwrite(&current_time, sizeof(time_t), 1, f);
        fclose(f);
    }
}

int license_is_valid()
{
    time_t now = time(NULL);
    time_t last_run = get_last_run_time();

    // 1) clock tampering detection
    if (now < last_run) {
        return 0; // invalid – clock tampered
    }

    // 2) expiry check
    if (now <= EXPIRE_TIMESTAMP) {
        set_last_run_time(now);
        return 1; // valid
    }

    // 3) expired
    return 0;
}

int license_days_left()
{
    time_t now = time(NULL);
    double seconds_left = difftime(EXPIRE_TIMESTAMP, now);
    int days = (int)(seconds_left / 86400); // 1 day = 86400s
    return days;
}


// --- routing Data Structure ---
typedef struct {
    const char *method;
    const char *uri;
    const char *action;
    const char *name;    
} route_entry;

route_entry routes_array[] = {
    {"GET",  "/members",                  "MemberBrowseController@index",         "members.index"},
    {"GET",  "/members/data",             "MemberBrowseController@data",          "members.data"},
    {"GET",  "/members/upazilas",         "MemberBrowseController@upazilas",      "members.upazilas"},
    {"POST", "/exports/queue",            "MemberExportController@queue",         "exports.queue"},
    {"GET",  "/exports/status",           "MemberExportController@status",        "exports.status"},
    {"GET",  "/exports/download/{file}",  "MemberExportController@download",      "exports.download"},
    // Array termination indicator - all fields must be NULL
    {NULL,   NULL,                        NULL,                                   NULL}
};

// Function for PHP to provide routing data
route_entry* get_laravel_routes() {
    return routes_array;
}

// Function for PHP to provide the count of routes
int get_routes_count() {
    int count = 0;
    for (int i = 0; routes_array[i].uri != NULL; i++) {
        count++;
    }
    return count;
}

