/**
 * Woo Bulk Product Creator - Admin JavaScript
 */
(function($) {
    'use strict';

    const WooBulk = {
        uploadedImages: [],
        removedIds: [],

        init: function() {
            this.bindEvents();
        },

        bindEvents: function() {
            // Upload zone events
            const uploadZone = $('#uploadZone');

            uploadZone.on('click', function(e) {
                if (!$(e.target).closest('#browseBtn').length && !$(e.target).closest('.remove-image').length) {
                    $('#fileInput').trigger('click');
                }
            });

            uploadZone.on('dragover', function(e) {
                e.preventDefault();
                $(this).addClass('dragover');
            });

            uploadZone.on('dragleave', function() {
                $(this).removeClass('dragover');
            });

            uploadZone.on('drop', function(e) {
                e.preventDefault();
                $(this).removeClass('dragover');
                const files = e.originalEvent.dataTransfer.files;
                if (files.length) {
                    WooBulk.handleFiles(files);
                }
            });

            $('#fileInput').on('change', function() {
                if (this.files.length) {
                    WooBulk.handleFiles(this.files);
                }
            });

            $('#browseBtn').on('click', function(e) {
                e.stopPropagation();
                $('#fileInput').trigger('click');
            });

            // Navigation buttons
            $('#nextStep').on('click', function() {
                WooBulk.goToStep(2);
            });

            $('#backBtn').on('click', function() {
                WooBulk.goToStep(1);
            });

            // Clear images
            $('#clearImages').on('click', function() {
                WooBulk.clearImages();
            });

            // Create category
            $('#createCategory').on('click', function() {
                WooBulk.createCategory();
            });

            // Create products
            $('#createProducts').on('click', function() {
                WooBulk.createProducts();
            });

            // Remove image preview
            $(document).on('click', '.remove-image', function() {
                const id = $(this).data('id');
                WooBulk.removeImage(id);
            });
        },

        handleFiles: function(files) {
            const formData = new FormData();

            for (let i = 0; i < files.length; i++) {
                formData.append('images[]', files[i]);
            }

            formData.append('nonce', wooBulkConfig.nonce);

            // Show progress
            $('#uploadProgress').show();
            $('#progressFill').css('width', '0%');
            $('#progressText').text(wooBulkConfig.strings.uploading);

            $.ajax({
                url: wooBulkConfig.ajax_url,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        WooBulk.uploadedImages = response.data.images.concat(WooBulk.uploadedImages);
                        WooBulk.renderPreviews();

                        // Update progress
                        const total = files.length;
                        const success = response.data.success;
                        const failed = response.data.failed;

                        $('#progressFill').css('width', '100%');
                        $('#progressText').text(`${success} ${wooBulkConfig.strings.upload_complete}`);

                        if (failed > 0) {
                            console.warn('Failed files:', response.data.errors);
                        }

                        // Show preview
                        setTimeout(function() {
                            $('#uploadProgress').hide();
                            $('#imagePreview').show();
                        }, 1000);
                    } else {
                        WooBulk.showError(response.data.message || wooBulkConfig.strings.error);
                        $('#uploadProgress').hide();
                    }
                },
                error: function() {
                    WooBulk.showError(wooBulkConfig.strings.error);
                    $('#uploadProgress').hide();
                }
            });
        },

        renderPreviews: function() {
            const grid = $('#previewGrid');
            grid.empty();

            WooBulk.uploadedImages.forEach(function(image) {
                const item = $(`
                    <div class="woo-bulk-preview-item" data-id="${image.id}">
                        <button type="button" class="remove-image" data-id="${image.id}">&times;</button>
                        <img src="${image.thumb}" alt="${image.name}">
                        <div class="file-name">${image.name}</div>
                    </div>
                `);
                grid.append(item);
            });
        },

        removeImage: function(id) {
            WooBulk.uploadedImages = WooBulk.uploadedImages.filter(img => img.id !== id);
            if (WooBulk.uploadedImages.length === 0) {
                $('#imagePreview').hide();
            } else {
                WooBulk.renderPreviews();
            }
        },

        clearImages: function() {
            WooBulk.uploadedImages = [];
            $('#previewGrid').empty();
            $('#imagePreview').hide();
            $('#fileInput').val('');
        },

        goToStep: function(step) {
            if (step === 2 && WooBulk.uploadedImages.length === 0) {
                alert(wooBulkConfig.strings.upload_images_first);
                return;
            }

            $('.woo-bulk-step').addClass('woo-bulk-hidden');
            $(`#step${step}`).removeClass('woo-bulk-hidden');
        },

        createCategory: function() {
            const name = $('#newCategory').val().trim();
            if (!name) {
                alert(wooBulkConfig.strings.select_category);
                return;
            }

            $.ajax({
                url: wooBulkConfig.ajax_url,
                type: 'POST',
                data: {
                    action: 'woo_bulk_create_category',
                    nonce: wooBulkConfig.nonce,
                    name: name
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        // Add new category to select
                        const select = $('#productCategory');
                        const option = $('<option></option>')
                            .attr('value', response.data.term_id)
                            .text(response.data.name);
                        select.append(option);
                        select.val(response.data.term_id);
                        $('#newCategory').val('');
                        alert(response.data.message);
                    } else {
                        alert(response.data.message || wooBulkConfig.strings.error);
                    }
                },
                error: function() {
                    alert(wooBulkConfig.strings.error);
                }
            });
        },

        createProducts: function() {
            const categoryId = $('#productCategory').val();

            // If user typed a new category but didn't create it, create it first
            let categoryIdToUse = categoryId;
            const newCategoryName = $('#newCategory').val().trim();

            if (!categoryId && newCategoryName) {
                // Create category first
                $.ajax({
                    url: wooBulkConfig.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'woo_bulk_create_category',
                        nonce: wooBulkConfig.nonce,
                        name: newCategoryName
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            categoryIdToUse = response.data.term_id;
                            WooBulk.performProductCreation(categoryIdToUse, newCategoryName);
                        } else {
                            alert(response.data.message || wooBulkConfig.strings.error);
                        }
                    },
                    error: function() {
                        alert(wooBulkConfig.strings.error);
                    }
                });
            } else {
                WooBulk.performProductCreation(categoryIdToUse, newCategoryName);
            }
        },

        performProductCreation: function(categoryId, newCategoryName) {
            if (!categoryId && !newCategoryName) {
                alert(wooBulkConfig.strings.select_category);
                return;
            }

            // Collect image IDs
            const imageIds = WooBulk.uploadedImages.map(img => img.id);

            // Build form data
            const formData = new FormData();
            formData.append('action', 'woo_bulk_create_products');
            formData.append('nonce', wooBulkConfig.nonce);
            formData.append('category_id', categoryId);
            formData.append('new_category', newCategoryName || '');
            formData.append('status', $('#productStatus').val());
            formData.append('product_type', $('#productType').val());
            formData.append('auto_name', $('#autoName').is(':checked') ? '1' : '0');
            formData.append('price', $('#productPrice').val() || '0');
            formData.append('description', $('#productDescription').val() || '');

            imageIds.forEach(function(id, index) {
                formData.append(`images[${index}]`, id);
            });

            // Show loading state
            $('#createProducts').prop('disabled', true).text(wooBulkConfig.strings.creating_products);

            $.ajax({
                url: wooBulkConfig.ajax_url,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    $('#createProducts').prop('disabled', false).text(wooBulkConfig.strings.create_products);

                    if (response.success) {
                        WooBulk.showResults(response.data);
                    } else {
                        alert(response.data.message || wooBulkConfig.strings.error);
                    }
                },
                error: function() {
                    $('#createProducts').prop('disabled', false).text(wooBulkConfig.strings.create_products);
                    alert(wooBulkConfig.strings.error);
                }
            });
        },

        showResults: function(data) {
            const container = $('#resultsContainer');
            const content = $('#resultsContent');
            content.empty();

            let html = `<div class="woo-bulk-results-summary">
                <strong>${data.success}</strong> ${wooBulkConfig.strings.products_created}`;
            if (data.failed > 0) {
                html += ` | <strong>${data.failed}</strong> failed`;
            }
            html += '</div>';

            data.products.forEach(function(product) {
                const classes = product.error ? 'result-error' : 'result-success';
                html += `<div class="woo-bulk-results ${classes}">`;
                html += `<div class="result-item">`;

                if (product.image) {
                    html += `<img src="${product.image}" alt="${product.name}">`;
                }

                html += `<div><strong>${product.name}</strong>`;

                if (product.error) {
                    html += `<br><span style="color: #dc3232;">${product.error}</span>`;
                } else if (product.url) {
                    html += ` <a href="${product.url}" target="_blank">[${wooBulkConfig.strings.edit_product}]</a>`;
                }

                html += '</div></div></div>';
            });

            content.html(html);
            container.show();
        },

        showError: function(message) {
            alert(message || wooBulkConfig.strings.error);
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        WooBulk.init();
    });

})(jQuery);
