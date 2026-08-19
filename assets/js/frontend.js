document.addEventListener("DOMContentLoaded", function () {
    var form = document.querySelector(".flt-form");

    if (!form) {
        return;
    }

    var requestTypeInputs = form.querySelectorAll('input[name="tipo_solicitacao"]');
    var dynamicBlocks = {
        atualizar: form.querySelector(".flt-dynamic--atualizar"),
        transferir: form.querySelector(".flt-dynamic--transferir"),
        cancelar: form.querySelector(".flt-dynamic--cancelar")
    };

    var cpfInputs = form.querySelectorAll(".flt-mask-cpf");
    var phoneInput = form.querySelector(".flt-mask-phone");
    var fileInput = form.querySelector('#flt_documento');
    var uploadBox = form.querySelector(".flt-upload");
    var uploadFileText = form.querySelector(".flt-upload__file");

    function onlyDigits(value) {
        return value.replace(/\D+/g, "");
    }

    function maskCpf(value) {
        var digits = onlyDigits(value).slice(0, 11);

        return digits
            .replace(/(\d{3})(\d)/, "$1.$2")
            .replace(/(\d{3})(\d)/, "$1.$2")
            .replace(/(\d{3})(\d{1,2})$/, "$1-$2");
    }

    function maskPhone(value) {
        var digits = onlyDigits(value).slice(0, 11);

        if (digits.length > 10) {
            return digits.replace(/(\d{2})(\d{5})(\d{0,4}).*/, "($1) $2-$3").replace(/-$/, "");
        }

        return digits.replace(/(\d{2})(\d{4,5})(\d{0,4}).*/, "($1) $2-$3").replace(/-$/, "");
    }

    function updateDynamicBlocks() {
        var selected = form.querySelector('input[name="tipo_solicitacao"]:checked');
        var selectedValue = selected ? selected.value : "";

        Object.keys(dynamicBlocks).forEach(function (key) {
            var block = dynamicBlocks[key];

            if (!block) {
                return;
            }

            var shouldShow = key === selectedValue;
            block.hidden = !shouldShow;

            block.querySelectorAll("input, select, textarea").forEach(function (field) {
                if (field.name === "novo_cpf" || field.name === "novo_nome" || field.name === "novo_cargo" || field.name === "novo_matricula" || field.name === "nova_secretaria") {
                    field.required = selectedValue === "transferir";
                } else if (field.name === "update_details") {
                    field.required = selectedValue === "atualizar";
                } else if (field.name === "cancel_reason") {
                    field.required = selectedValue === "cancelar";
                }
            });
        });
    }

    function updateSelectedFile() {
        if (!fileInput || !uploadFileText) {
            return;
        }

        if (fileInput.files && fileInput.files.length > 0) {
            uploadFileText.hidden = false;
            uploadFileText.textContent = fltFormData.messages.fileSelected + " " + fileInput.files[0].name;
        } else {
            uploadFileText.hidden = true;
            uploadFileText.textContent = "";
        }
    }

    cpfInputs.forEach(function (input) {
        input.addEventListener("input", function () {
            input.value = maskCpf(input.value);
        });
    });

    if (phoneInput) {
        phoneInput.addEventListener("input", function () {
            phoneInput.value = maskPhone(phoneInput.value);
        });
    }

    requestTypeInputs.forEach(function (input) {
        input.addEventListener("change", updateDynamicBlocks);
    });

    if (fileInput) {
        fileInput.addEventListener("change", updateSelectedFile);
    }

    if (uploadBox && fileInput) {
        ["dragenter", "dragover"].forEach(function (eventName) {
            uploadBox.addEventListener(eventName, function (event) {
                event.preventDefault();
                uploadBox.classList.add("is-dragover");
            });
        });

        ["dragleave", "drop"].forEach(function (eventName) {
            uploadBox.addEventListener(eventName, function (event) {
                event.preventDefault();
                uploadBox.classList.remove("is-dragover");
            });
        });

        uploadBox.addEventListener("drop", function (event) {
            if (event.dataTransfer && event.dataTransfer.files.length) {
                fileInput.files = event.dataTransfer.files;
                updateSelectedFile();
            }
        });
    }

    updateDynamicBlocks();
    updateSelectedFile();
});

