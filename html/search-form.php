<?php
global $listname;
global $query;
?>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-auto">
            <search>
                <form action="<?= $_SERVER['SCRIPT_NAME'] ?>" method="get">
                    <div class="row align-items-center">
                        <div class="col-auto">
                            <label for="search-input" class="col-form-label">Search <?= $listname ?>:</label>
                        </div>
                        <div class="col-auto">
                            <input class="form-control" type="search" id="search-input" name="query"
                                   value="<?= htmlspecialchars($query) ?>" placeholder="Search..."
                                   title="Double quote phrases, minus to exclude">
                        </div>
                        <div class="col-auto">
                            <button class="btn btn-primary" id="search-button" type="submit" disabled><i
                                        class="bi bi-search"></i>&nbsp;Search
                            </button>
                        </div>
                    </div>
                    <input type="hidden" name="listname" value="<?= $listname ?>">
                    <input type="hidden" name="page" value=1>
                </form>
                <script>
                    $(document).ready(function () {
                        const searchInput = $('#search-input');

                        searchInput.on('input', updateSearchButton);

                        function updateSearchButton() {
                            // Check if the input is not empty
                            let isEmpty = searchInput.val().trim() === "";

                            // Set the 'disabled' property based on that condition
                            $('#search-button').prop('disabled', isEmpty);
                        }

                        updateSearchButton();
                    });
                </script>
            </search>
        </div>
    </div>
</div>
<script>
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]')
    const tooltipList = [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl))
</script>
