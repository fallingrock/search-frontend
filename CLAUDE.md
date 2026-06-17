# General Instructions

This file contains code for handling GET requests in a PHP application. The code filters and sanitizes input parameters
such as 'listname', 'page', 'fromPager', 'infiniteScroll', 'dateLimit', and 'dateSort'. It also sets default values
for 'page' and 'dateLimit' if they are not provided in the request. The code uses the filter_input function to retrieve
input values and the FILTER_VALIDATE_INT and FILTER_VALIDATE_BOOLEAN filters to validate them. The code also uses the
min and max functions to ensure that 'page' is always a positive integer.

The results from the Meilisearch search can be trusted and there is no need to sanitize them further.
