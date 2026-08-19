<?php

if (! defined('ABSPATH')) {
    exit;
}

final class FLT_Plugin
{
    const POST_TYPE = 'flt_solicitacao';
    const OPTION_SECRETARIAS = 'flt_secretarias';
    const NONCE_ACTION = 'flt_submit_form';
    const MAX_FILE_SIZE = 10485760;

    /**
     * @var FLT_Plugin|null
     */
    private static $instance = null;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        register_activation_hook(FLT_PLUGIN_FILE, array($this, 'activate'));

        add_action('init', array($this, 'register_post_type'));
        add_action('init', array($this, 'register_post_status'));
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
        add_shortcode('formulario_linha_telefonica', array($this, 'render_shortcode'));
        add_action('admin_post_flt_submit_request', array($this, 'handle_form_submission'));
        add_action('admin_post_nopriv_flt_submit_request', array($this, 'handle_form_submission'));

        add_action('add_meta_boxes', array($this, 'register_meta_boxes'));
        add_action('save_post_' . self::POST_TYPE, array($this, 'save_admin_meta_box'));
        add_filter('manage_' . self::POST_TYPE . '_posts_columns', array($this, 'register_admin_columns'));
        add_action('manage_' . self::POST_TYPE . '_posts_custom_column', array($this, 'render_admin_columns'), 10, 2);
        add_action('restrict_manage_posts', array($this, 'render_admin_filters'));
        add_action('pre_get_posts', array($this, 'apply_admin_filters'));

        add_action('admin_menu', array($this, 'register_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
    }

    public function activate()
    {
        $this->register_post_type();
        $this->register_post_status();

        if (! get_option(self::OPTION_SECRETARIAS)) {
            add_option(
                self::OPTION_SECRETARIAS,
                array(
                    'Administracao',
                    'Educacao',
                    'Saude',
                    'Tecnologia da Informacao',
                    'Recursos Humanos',
                )
            );
        }

        flush_rewrite_rules();
    }

    public function register_post_type()
    {
        register_post_type(
            self::POST_TYPE,
            array(
                'labels' => array(
                    'name' => 'Solicitacoes de Linha',
                    'singular_name' => 'Solicitacao de Linha',
                    'menu_name' => 'Linhas Telefonicas',
                    'add_new_item' => 'Nova Solicitacao',
                    'edit_item' => 'Editar Solicitacao',
                    'new_item' => 'Nova Solicitacao',
                    'view_item' => 'Ver Solicitacao',
                    'search_items' => 'Buscar Solicitacoes',
                ),
                'public' => false,
                'show_ui' => true,
                'show_in_menu' => true,
                'menu_icon' => 'dashicons-phone',
                'supports' => array('title'),
                'capability_type' => 'post',
                'map_meta_cap' => true,
            )
        );
    }

    public function register_post_status()
    {
        $statuses = $this->get_status_labels();

        foreach ($statuses as $status_key => $label) {
            register_post_status(
                'flt_' . $status_key,
                array(
                    'label' => $label,
                    'public' => false,
                    'internal' => false,
                    'protected' => true,
                    'show_in_admin_all_list' => true,
                    'show_in_admin_status_list' => true,
                    'label_count' => _n_noop(
                        $label . ' <span class="count">(%s)</span>',
                        $label . ' <span class="count">(%s)</span>',
                        'formulario-linha-telefonica'
                    ),
                )
            );
        }
    }

    public function register_assets()
    {
        wp_register_style(
            'flt-font-awesome',
            'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css',
            array(),
            '6.5.2'
        );

        wp_register_style(
            'flt-frontend',
            FLT_PLUGIN_URL . 'assets/css/frontend.css',
            array(),
            FLT_PLUGIN_VERSION
        );

        wp_register_script(
            'flt-frontend',
            FLT_PLUGIN_URL . 'assets/js/frontend.js',
            array(),
            FLT_PLUGIN_VERSION,
            true
        );
    }

    public function render_shortcode()
    {
        wp_enqueue_style('flt-font-awesome');
        wp_enqueue_style('flt-frontend');
        wp_enqueue_script('flt-frontend');

        wp_localize_script(
            'flt-frontend',
            'fltFormData',
            array(
                'messages' => array(
                    'fileSelected' => 'Arquivo selecionado:',
                    'remove' => 'Remover',
                    'dropActive' => 'Solte o arquivo para anexar.',
                ),
            )
        );

        $secretarias = $this->get_secretarias();
        $form_data = $this->get_form_data();
        $message = $this->get_feedback_message();

        ob_start();
        ?>
        <div class="flt-shell">
            <div class="flt-card">
                <div class="flt-hero">
                    <div class="flt-hero__icon">
                        <?php echo $this->get_icon('phone'); ?>
                    </div>
                    <div class="flt-hero__copy">
                        <h2>Cadastro / Atualizacao de Linha Telefonica</h2>
                        <p>Preencha os dados abaixo para cadastrar ou atualizar sua linha telefonica.</p>
                    </div>
                    <div class="flt-hero__graphic" aria-hidden="true">
                        <?php echo $this->get_icon('waves'); ?>
                    </div>
                </div>

                <?php if ($message) : ?>
                    <div class="flt-alert flt-alert--<?php echo esc_attr($message['type']); ?>">
                        <?php echo esc_html($message['text']); ?>
                    </div>
                <?php endif; ?>

                <form class="flt-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="flt_submit_request">
                    <?php wp_nonce_field(self::NONCE_ACTION, 'flt_nonce'); ?>

                    <section class="flt-section">
                        <div class="flt-section__heading">
                            <span class="flt-section__icon"><?php echo $this->get_icon('user'); ?></span>
                            <div class="flt-section__title">
                                <h3>1. Dados do Servidor</h3>
                                <span></span>
                            </div>
                        </div>

                        <div class="flt-grid flt-grid--three">
                            <?php echo $this->render_input('nome_completo', 'Nome completo', 'text', 'Seu nome completo', true, $form_data); ?>
                            <?php echo $this->render_input('cargo', 'Cargo', 'text', 'Ex.: Tecnico em Informatica', true, $form_data); ?>
                            <?php echo $this->render_input('matricula', 'Matricula', 'text', 'Digite sua matricula', true, $form_data); ?>
                            <?php echo $this->render_input('cpf', 'CPF', 'text', '000.000.000-00', true, $form_data, 'flt-mask-cpf'); ?>
                            <div class="flt-field flt-field--span-2">
                                <label for="flt_secretaria">Secretaria <span>*</span></label>
                                <select name="secretaria" id="flt_secretaria" required>
                                    <option value="">Selecione sua secretaria</option>
                                    <?php foreach ($secretarias as $secretaria) : ?>
                                        <option value="<?php echo esc_attr($secretaria); ?>" <?php selected($form_data['secretaria'], $secretaria); ?>>
                                            <?php echo esc_html($secretaria); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </section>

                    <section class="flt-section">
                        <div class="flt-section__heading">
                            <span class="flt-section__icon"><?php echo $this->get_icon('mobile'); ?></span>
                            <div class="flt-section__title">
                                <h3>2. Dados da Linha</h3>
                                <span></span>
                            </div>
                        </div>

                        <div class="flt-grid flt-grid--two">
                            <div class="flt-field">
                                <label for="flt_numero_linha">Numero da linha <span>*</span></label>
                                <input class="flt-mask-phone" type="text" id="flt_numero_linha" name="numero_linha" placeholder="(00) 00000-0000" required value="<?php echo esc_attr($form_data['numero_linha']); ?>">
                                <small>Informe o numero da linha com DDD.</small>
                            </div>

                            <div class="flt-field">
                                <label>Tipo de solicitacao <span>*</span></label>
                                <div class="flt-radio-list">
                                    <?php foreach ($this->get_request_types() as $type => $config) : ?>
                                        <label class="flt-radio-card">
                                            <input type="radio" name="tipo_solicitacao" value="<?php echo esc_attr($type); ?>" <?php checked($form_data['tipo_solicitacao'], $type); ?> required>
                                            <span class="flt-radio-card__icon flt-radio-card__icon--<?php echo esc_attr($type); ?>">
                                                <i class="fas <?php echo esc_attr($config['icon']); ?>" aria-hidden="true"></i>
                                            </span>
                                            <span class="flt-radio-card__text"><?php echo esc_html($config['label']); ?></span>
                                            <span class="flt-radio-card__control" aria-hidden="true"></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="flt-dynamic-fields">
                            <div class="flt-dynamic flt-dynamic--atualizar" hidden>
                                <div class="flt-field">
                                    <label for="flt_update_details">Informacoes a serem atualizadas <span>*</span></label>
                                    <textarea id="flt_update_details" name="update_details" rows="4" placeholder="Descreva o que precisa ser atualizado"><?php echo esc_textarea($form_data['update_details']); ?></textarea>
                                </div>
                            </div>

                            <div class="flt-dynamic flt-dynamic--transferir" hidden>
                                <div class="flt-grid flt-grid--three">
                                    <?php echo $this->render_input('novo_nome', 'Novo responsavel', 'text', 'Nome completo do novo responsavel', false, $form_data); ?>
                                    <?php echo $this->render_input('novo_cargo', 'Cargo', 'text', 'Cargo do novo responsavel', false, $form_data); ?>
                                    <?php echo $this->render_input('novo_matricula', 'Matricula', 'text', 'Matricula do novo responsavel', false, $form_data); ?>
                                    <?php echo $this->render_input('novo_cpf', 'CPF', 'text', '000.000.000-00', false, $form_data, 'flt-mask-cpf'); ?>
                                    <div class="flt-field flt-field--span-2">
                                        <label for="flt_nova_secretaria">Nova secretaria <span>*</span></label>
                                        <select name="nova_secretaria" id="flt_nova_secretaria">
                                            <option value="">Selecione a secretaria de destino</option>
                                            <?php foreach ($secretarias as $secretaria) : ?>
                                                <option value="<?php echo esc_attr($secretaria); ?>" <?php selected($form_data['nova_secretaria'], $secretaria); ?>>
                                                    <?php echo esc_html($secretaria); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="flt-dynamic flt-dynamic--cancelar" hidden>
                                <div class="flt-field">
                                    <label for="flt_cancel_reason">Motivo do cancelamento <span>*</span></label>
                                    <textarea id="flt_cancel_reason" name="cancel_reason" rows="4" placeholder="Explique o motivo do cancelamento"><?php echo esc_textarea($form_data['cancel_reason']); ?></textarea>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="flt-section">
                        <div class="flt-section__heading">
                            <span class="flt-section__icon"><?php echo $this->get_icon('attachment'); ?></span>
                            <div class="flt-section__title">
                                <h3>3. Documento Comprobatorio</h3>
                                <span></span>
                            </div>
                        </div>

                        <div class="flt-field">
                            <label for="flt_documento">Anexe a copia de um documento <span>*</span></label>
                            <label class="flt-upload" for="flt_documento">
                                <input type="file" id="flt_documento" name="documento" accept=".pdf,.jpg,.jpeg,.png" required>
                                <div class="flt-upload__inner">
                                    <div class="flt-upload__icon"><?php echo $this->get_icon('upload'); ?></div>
                                    <div class="flt-upload__copy">
                                        <strong>Clique para anexar ou arraste o arquivo aqui</strong>
                                        <span>Formatos aceitos: PDF, JPG, JPEG, PNG</span>
                                        <span>Tamanho maximo: 10MB</span>
                                    </div>
                                </div>
                                <div class="flt-upload__file" hidden></div>
                            </label>
                            <small>Exemplos de documentos aceitos: documento de identificacao, comprovante de residencia ou termo de autorizacao.</small>
                        </div>
                    </section>

                    <section class="flt-note">
                        <div class="flt-note__copy">
                            <div class="flt-note__title">
                                <span><?php echo $this->get_icon('info'); ?></span>
                                <strong>Observacoes importantes</strong>
                            </div>
                            <ul>
                                <li>As informacoes preenchidas serao analisadas pelo setor responsavel.</li>
                                <li>O acompanhamento da solicitacao pode ser feito na area "Minhas Solicitacoes".</li>
                                <li>Em caso de duvidas, entre em contato com o suporte da sua secretaria.</li>
                            </ul>
                        </div>
                        <div class="flt-note__graphic" aria-hidden="true">
                            <?php echo $this->get_icon('support'); ?>
                        </div>
                    </section>

                    <div class="flt-actions">
                        <button type="reset" class="flt-button flt-button--ghost">Cancelar</button>
                        <button type="submit" class="flt-button flt-button--primary">
                            Enviar solicitacao
                            <span><?php echo $this->get_icon('send'); ?></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    public function handle_form_submission()
    {
        if (! isset($_POST['flt_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['flt_nonce'])), self::NONCE_ACTION)) {
            $this->redirect_with_feedback('error', 'Nao foi possivel validar o envio do formulario.');
        }

        $data = $this->sanitize_request($_POST);
        $validation = $this->validate_submission($data);

        if (is_wp_error($validation)) {
            $this->redirect_with_feedback('error', $validation->get_error_message(), $data);
        }

        $post_id = wp_insert_post(
            array(
                'post_type' => self::POST_TYPE,
                'post_status' => 'flt_pendente',
                'post_title' => sprintf('%s - %s', $data['nome_completo'], $data['numero_linha']),
            ),
            true
        );

        if (is_wp_error($post_id)) {
            $this->redirect_with_feedback('error', 'Nao foi possivel registrar a solicitacao no momento.', $data);
        }

        $protocol = $this->generate_protocol($post_id);

        update_post_meta($post_id, '_flt_protocol', $protocol);
        update_post_meta($post_id, '_flt_data', $data);
        update_post_meta($post_id, '_flt_status', 'pendente');
        update_post_meta($post_id, '_flt_created_by', get_current_user_id());

        $attachment_id = $this->handle_upload($post_id);

        if (is_wp_error($attachment_id)) {
            wp_delete_post($post_id, true);
            $this->redirect_with_feedback('error', $attachment_id->get_error_message(), $data);
        }

        update_post_meta($post_id, '_flt_attachment_id', $attachment_id);

        $this->redirect_with_feedback('success', 'Solicitacao enviada com sucesso. Protocolo gerado: ' . $protocol);
    }

    public function register_meta_boxes()
    {
        add_meta_box(
            'flt_request_details',
            'Detalhes da solicitacao',
            array($this, 'render_request_meta_box'),
            self::POST_TYPE,
            'normal',
            'high'
        );
    }

    public function render_request_meta_box($post)
    {
        $data = get_post_meta($post->ID, '_flt_data', true);
        $attachment_id = (int) get_post_meta($post->ID, '_flt_attachment_id', true);
        $current_status = get_post_meta($post->ID, '_flt_status', true);

        wp_nonce_field('flt_admin_meta_box', 'flt_admin_meta_box_nonce');

        if (! is_array($data)) {
            $data = array();
        }

        echo '<table class="widefat striped" style="margin-bottom:16px;">';
        echo '<tbody>';

        foreach ($this->get_detail_rows($data) as $label => $value) {
            echo '<tr>';
            echo '<th style="width:220px;">' . esc_html($label) . '</th>';
            echo '<td>' . wp_kses_post(nl2br(esc_html($value))) . '</td>';
            echo '</tr>';
        }

        echo '</tbody>';
        echo '</table>';

        echo '<p><strong>Protocolo:</strong> ' . esc_html((string) get_post_meta($post->ID, '_flt_protocol', true)) . '</p>';

        if ($attachment_id) {
            $attachment_url = wp_get_attachment_url($attachment_id);
            if ($attachment_url) {
                echo '<p><strong>Documento anexado:</strong> <a href="' . esc_url($attachment_url) . '" target="_blank" rel="noopener noreferrer">Visualizar arquivo</a></p>';
            }
        }

        echo '<p><label for="flt_status"><strong>Status administrativo</strong></label><br>';
        echo '<select name="flt_status" id="flt_status">';
        foreach ($this->get_status_labels() as $status_key => $label) {
            printf(
                '<option value="%1$s" %2$s>%3$s</option>',
                esc_attr($status_key),
                selected($current_status, $status_key, false),
                esc_html($label)
            );
        }
        echo '</select></p>';

        echo '<p><label for="flt_admin_notes"><strong>Observacoes administrativas</strong></label><br>';
        echo '<textarea name="flt_admin_notes" id="flt_admin_notes" rows="5" style="width:100%;">' . esc_textarea((string) get_post_meta($post->ID, '_flt_admin_notes', true)) . '</textarea></p>';
    }

    public function save_admin_meta_box($post_id)
    {
        if (! isset($_POST['flt_admin_meta_box_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['flt_admin_meta_box_nonce'])), 'flt_admin_meta_box')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        $status = isset($_POST['flt_status']) ? sanitize_key(wp_unslash($_POST['flt_status'])) : 'pendente';
        $allowed_statuses = array_keys($this->get_status_labels());

        if (! in_array($status, $allowed_statuses, true)) {
            $status = 'pendente';
        }

        update_post_meta($post_id, '_flt_status', $status);
        remove_action('save_post_' . self::POST_TYPE, array($this, 'save_admin_meta_box'));
        wp_update_post(
            array(
                'ID' => $post_id,
                'post_status' => 'flt_' . $status,
            )
        );
        add_action('save_post_' . self::POST_TYPE, array($this, 'save_admin_meta_box'));

        $notes = isset($_POST['flt_admin_notes']) ? sanitize_textarea_field(wp_unslash($_POST['flt_admin_notes'])) : '';
        update_post_meta($post_id, '_flt_admin_notes', $notes);
    }

    public function register_admin_columns($columns)
    {
        return array(
            'cb' => $columns['cb'],
            'title' => 'Solicitacao',
            'protocol' => 'Protocolo',
            'servidor' => 'Servidor',
            'matricula' => 'Matricula',
            'secretaria' => 'Secretaria',
            'linha' => 'Numero da linha',
            'tipo' => 'Tipo',
            'status' => 'Status',
            'date' => 'Data',
        );
    }

    public function render_admin_columns($column, $post_id)
    {
        $data = get_post_meta($post_id, '_flt_data', true);
        $status = get_post_meta($post_id, '_flt_status', true);

        if (! is_array($data)) {
            $data = array();
        }

        switch ($column) {
            case 'protocol':
                echo esc_html((string) get_post_meta($post_id, '_flt_protocol', true));
                break;
            case 'servidor':
                echo esc_html($data['nome_completo'] ?? '');
                break;
            case 'matricula':
                echo esc_html($data['matricula'] ?? '');
                break;
            case 'secretaria':
                echo esc_html($data['secretaria'] ?? '');
                break;
            case 'linha':
                echo esc_html($data['numero_linha'] ?? '');
                break;
            case 'tipo':
                $types = $this->get_request_types();
                $type_key = $data['tipo_solicitacao'] ?? '';
                echo esc_html($types[$type_key]['label'] ?? $type_key);
                break;
            case 'status':
                echo esc_html($this->get_status_labels()[$status] ?? ucfirst($status));
                break;
        }
    }

    public function render_admin_filters($post_type)
    {
        if (self::POST_TYPE !== $post_type) {
            return;
        }

        $current_secretaria = isset($_GET['flt_secretaria']) ? sanitize_text_field(wp_unslash($_GET['flt_secretaria'])) : '';
        $current_tipo = isset($_GET['flt_tipo']) ? sanitize_text_field(wp_unslash($_GET['flt_tipo'])) : '';
        $current_status = isset($_GET['flt_status_filter']) ? sanitize_text_field(wp_unslash($_GET['flt_status_filter'])) : '';

        echo '<select name="flt_secretaria">';
        echo '<option value="">Todas as secretarias</option>';
        foreach ($this->get_secretarias() as $secretaria) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($secretaria), selected($current_secretaria, $secretaria, false), esc_html($secretaria));
        }
        echo '</select>';

        echo '<select name="flt_tipo">';
        echo '<option value="">Todos os tipos</option>';
        foreach ($this->get_request_types() as $key => $config) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($key), selected($current_tipo, $key, false), esc_html($config['label']));
        }
        echo '</select>';

        echo '<select name="flt_status_filter">';
        echo '<option value="">Todos os status</option>';
        foreach ($this->get_status_labels() as $key => $label) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($key), selected($current_status, $key, false), esc_html($label));
        }
        echo '</select>';
    }

    public function apply_admin_filters($query)
    {
        if (! is_admin() || ! $query->is_main_query()) {
            return;
        }

        if (self::POST_TYPE !== $query->get('post_type')) {
            return;
        }

        $meta_query = array();

        if (! empty($_GET['flt_secretaria'])) {
            $meta_query[] = array(
                'key' => '_flt_data',
                'value' => sprintf('s:%d:"%s";', strlen(sanitize_text_field(wp_unslash($_GET['flt_secretaria']))), sanitize_text_field(wp_unslash($_GET['flt_secretaria']))),
                'compare' => 'LIKE',
            );
        }

        if (! empty($_GET['flt_tipo'])) {
            $meta_query[] = array(
                'key' => '_flt_data',
                'value' => sprintf('s:%d:"%s";', strlen(sanitize_text_field(wp_unslash($_GET['flt_tipo']))), sanitize_text_field(wp_unslash($_GET['flt_tipo']))),
                'compare' => 'LIKE',
            );
        }

        if (! empty($_GET['flt_status_filter'])) {
            $meta_query[] = array(
                'key' => '_flt_status',
                'value' => sanitize_text_field(wp_unslash($_GET['flt_status_filter'])),
            );
        }

        if ($meta_query) {
            $query->set('meta_query', $meta_query);
        }
    }

    public function register_settings_page()
    {
        add_submenu_page(
            'edit.php?post_type=' . self::POST_TYPE,
            'Configuracoes',
            'Configuracoes',
            'manage_options',
            'flt-settings',
            array($this, 'render_settings_page')
        );
    }

    public function register_settings()
    {
        register_setting(
            'flt_settings',
            self::OPTION_SECRETARIAS,
            array(
                'type' => 'array',
                'sanitize_callback' => array($this, 'sanitize_secretarias_option'),
                'default' => array(),
            )
        );
    }

    public function sanitize_secretarias_option($value)
    {
        if (! is_array($value)) {
            $value = preg_split('/\r\n|\r|\n/', (string) $value);
        }

        $clean = array();

        foreach ($value as $item) {
            $item = trim(wp_strip_all_tags((string) $item));
            if ($item !== '') {
                $clean[] = $item;
            }
        }

        return array_values(array_unique($clean));
    }

    public function render_settings_page()
    {
        ?>
        <div class="wrap">
            <h1>Configuracoes do Formulario de Linha Telefonica</h1>
            <p>Cadastre as secretarias disponiveis, uma por linha.</p>

            <form method="post" action="options.php">
                <?php settings_fields('flt_settings'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="flt_secretarias">Secretarias</label></th>
                        <td>
                            <textarea id="flt_secretarias" name="<?php echo esc_attr(self::OPTION_SECRETARIAS); ?>" rows="10" class="large-text"><?php echo esc_textarea(implode("\n", $this->get_secretarias())); ?></textarea>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Salvar configuracoes'); ?>
            </form>

            <p>Use o shortcode <code>[formulario_linha_telefonica]</code> em qualquer pagina para exibir o formulario.</p>
        </div>
        <?php
    }

    private function validate_submission($data)
    {
        if ($data['nome_completo'] === '' || $data['cargo'] === '' || $data['matricula'] === '' || $data['cpf'] === '' || $data['secretaria'] === '' || $data['numero_linha'] === '' || $data['tipo_solicitacao'] === '') {
            return new WP_Error('required_fields', 'Preencha todos os campos obrigatorios do formulario.');
        }

        if (! $this->is_valid_cpf($data['cpf'])) {
            return new WP_Error('invalid_cpf', 'Informe um CPF valido.');
        }

        if (strlen(preg_replace('/\D+/', '', $data['numero_linha'])) < 10) {
            return new WP_Error('invalid_phone', 'Informe um numero de linha valido com DDD.');
        }

        if ('atualizar' === $data['tipo_solicitacao'] && $data['update_details'] === '') {
            return new WP_Error('update_required', 'Descreva as informacoes que serao atualizadas.');
        }

        if ('transferir' === $data['tipo_solicitacao']) {
            $required = array('novo_nome', 'novo_cargo', 'novo_matricula', 'novo_cpf', 'nova_secretaria');
            foreach ($required as $field) {
                if (empty($data[$field])) {
                    return new WP_Error('transfer_required', 'Preencha todos os dados do novo responsavel para transferir a linha.');
                }
            }

            if (! $this->is_valid_cpf($data['novo_cpf'])) {
                return new WP_Error('transfer_cpf', 'Informe um CPF valido para o novo responsavel.');
            }
        }

        if ('cancelar' === $data['tipo_solicitacao'] && $data['cancel_reason'] === '') {
            return new WP_Error('cancel_required', 'Informe o motivo do cancelamento.');
        }

        if (empty($_FILES['documento']['name'])) {
            return new WP_Error('file_required', 'Anexe um documento antes de enviar a solicitacao.');
        }

        if (! empty($_FILES['documento']['size']) && (int) $_FILES['documento']['size'] > self::MAX_FILE_SIZE) {
            return new WP_Error('file_size', 'O arquivo anexado deve ter no maximo 10MB.');
        }

        return true;
    }

    private function handle_upload($post_id)
    {
        if (empty($_FILES['documento']['name'])) {
            return new WP_Error('upload_missing', 'Nenhum arquivo foi enviado.');
        }

        $file_type = wp_check_filetype_and_ext($_FILES['documento']['tmp_name'], $_FILES['documento']['name']);
        $allowed = array('pdf', 'jpg', 'jpeg', 'png');

        if (empty($file_type['ext']) || ! in_array($file_type['ext'], $allowed, true)) {
            return new WP_Error('upload_invalid', 'Formato de arquivo invalido. Utilize PDF, JPG, JPEG ou PNG.');
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        add_filter('upload_dir', array($this, 'filter_upload_dir'));
        $attachment_id = media_handle_upload('documento', $post_id);
        remove_filter('upload_dir', array($this, 'filter_upload_dir'));

        if (is_wp_error($attachment_id)) {
            return new WP_Error('upload_failed', 'Nao foi possivel enviar o documento. Tente novamente.');
        }

        update_post_meta($attachment_id, '_flt_private_upload', 1);

        return $attachment_id;
    }

    public function filter_upload_dir($dirs)
    {
        $dirs['subdir'] = '/linha-telefonica';
        $dirs['path'] = $dirs['basedir'] . $dirs['subdir'];
        $dirs['url'] = $dirs['baseurl'] . $dirs['subdir'];

        return $dirs;
    }

    private function sanitize_request($request)
    {
        $fields = array(
            'nome_completo',
            'cargo',
            'matricula',
            'cpf',
            'secretaria',
            'numero_linha',
            'tipo_solicitacao',
            'update_details',
            'novo_nome',
            'novo_cargo',
            'novo_matricula',
            'novo_cpf',
            'nova_secretaria',
            'cancel_reason',
        );

        $data = array();

        foreach ($fields as $field) {
            $value = isset($request[$field]) ? wp_unslash($request[$field]) : '';
            $data[$field] = in_array($field, array('update_details', 'cancel_reason'), true)
                ? sanitize_textarea_field($value)
                : sanitize_text_field($value);
        }

        return $data;
    }

    private function redirect_with_feedback($type, $message, $data = array())
    {
        $redirect = wp_get_referer() ? wp_get_referer() : home_url('/');
        $payload = array(
            'flt_message' => $message,
            'flt_type' => $type,
        );

        if ($data) {
            $payload['flt_form_data'] = wp_json_encode($data);
        }

        wp_safe_redirect(add_query_arg($payload, $redirect));
        exit;
    }

    private function get_feedback_message()
    {
        if (empty($_GET['flt_message']) || empty($_GET['flt_type'])) {
            return null;
        }

        return array(
            'text' => sanitize_text_field(wp_unslash($_GET['flt_message'])),
            'type' => sanitize_key(wp_unslash($_GET['flt_type'])),
        );
    }

    private function get_form_data()
    {
        $defaults = array(
            'nome_completo' => '',
            'cargo' => '',
            'matricula' => '',
            'cpf' => '',
            'secretaria' => '',
            'numero_linha' => '',
            'tipo_solicitacao' => '',
            'update_details' => '',
            'novo_nome' => '',
            'novo_cargo' => '',
            'novo_matricula' => '',
            'novo_cpf' => '',
            'nova_secretaria' => '',
            'cancel_reason' => '',
        );

        if (empty($_GET['flt_form_data'])) {
            return $defaults;
        }

        $decoded = json_decode(wp_unslash($_GET['flt_form_data']), true);

        if (! is_array($decoded)) {
            return $defaults;
        }

        return wp_parse_args($decoded, $defaults);
    }

    private function get_request_types()
    {
        return array(
            'cadastrar' => array(
                'label' => 'Cadastrar nova linha',
                'icon' => 'fa-plus',
            ),
            'atualizar' => array(
                'label' => 'Atualizar dados da linha',
                'icon' => 'fa-pen-to-square',
            ),
            'transferir' => array(
                'label' => 'Transferir linha',
                'icon' => 'fa-arrows-left-right',
            ),
            'cancelar' => array(
                'label' => 'Cancelar linha',
                'icon' => 'fa-trash-can',
            ),
        );
    }

    private function get_status_labels()
    {
        return array(
            'pendente' => 'Pendente',
            'em_analise' => 'Em analise',
            'aprovada' => 'Aprovada',
            'rejeitada' => 'Rejeitada',
            'concluida' => 'Concluida',
            'cancelada' => 'Cancelada',
        );
    }

    private function get_secretarias()
    {
        $secretarias = get_option(self::OPTION_SECRETARIAS, array());

        if (! is_array($secretarias) || ! $secretarias) {
            return array();
        }

        return $secretarias;
    }

    private function get_detail_rows($data)
    {
        $types = $this->get_request_types();

        $rows = array(
            'Nome completo' => $data['nome_completo'] ?? '',
            'Cargo' => $data['cargo'] ?? '',
            'Matricula' => $data['matricula'] ?? '',
            'CPF' => $data['cpf'] ?? '',
            'Secretaria' => $data['secretaria'] ?? '',
            'Numero da linha' => $data['numero_linha'] ?? '',
            'Tipo de solicitacao' => $types[$data['tipo_solicitacao']]['label'] ?? '',
        );

        if (! empty($data['update_details'])) {
            $rows['Informacoes a atualizar'] = $data['update_details'];
        }

        if (! empty($data['novo_nome'])) {
            $rows['Novo responsavel'] = $data['novo_nome'];
            $rows['Novo cargo'] = $data['novo_cargo'] ?? '';
            $rows['Nova matricula'] = $data['novo_matricula'] ?? '';
            $rows['Novo CPF'] = $data['novo_cpf'] ?? '';
            $rows['Nova secretaria'] = $data['nova_secretaria'] ?? '';
        }

        if (! empty($data['cancel_reason'])) {
            $rows['Motivo do cancelamento'] = $data['cancel_reason'];
        }

        return $rows;
    }

    private function generate_protocol($post_id)
    {
        return '#' . str_pad((string) $post_id, 6, '0', STR_PAD_LEFT);
    }

    private function render_input($name, $label, $type, $placeholder, $required, $form_data, $class = '')
    {
        ob_start();
        ?>
        <div class="flt-field">
            <label for="flt_<?php echo esc_attr($name); ?>">
                <?php echo esc_html($label); ?><?php if ($required) : ?> <span>*</span><?php endif; ?>
            </label>
            <input
                type="<?php echo esc_attr($type); ?>"
                id="flt_<?php echo esc_attr($name); ?>"
                name="<?php echo esc_attr($name); ?>"
                placeholder="<?php echo esc_attr($placeholder); ?>"
                value="<?php echo esc_attr($form_data[$name] ?? ''); ?>"
                <?php echo $required ? 'required' : ''; ?>
                class="<?php echo esc_attr($class); ?>"
            >
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private function is_valid_cpf($cpf)
    {
        $cpf = preg_replace('/\D+/', '', $cpf);

        if (11 !== strlen($cpf) || preg_match('/(\d)\1{10}/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $cpf[$i] * (($t + 1) - $i);
            }

            $digit = ((10 * $sum) % 11) % 10;

            if ((int) $cpf[$t] !== $digit) {
                return false;
            }
        }

        return true;
    }

    private function get_icon($icon)
    {
        $icons = array(
            'phone' => '<svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M20.5 8C18 8 16 10 16 12.5C16 36.5 35.5 56 59.5 56C62 56 64 54 64 51.5V42.8C64 40.7 62.5 38.9 60.4 38.5L46.4 35.6C44.6 35.2 42.7 35.8 41.5 37L35.9 42.6C28.8 39 23 33.2 19.4 26.1L25 20.5C26.2 19.3 26.8 17.4 26.4 15.6L23.5 1.6C23.1 -0.5 21.3 -2 19.2 -2H10.5" transform="translate(0 8)" fill="currentColor"/></svg>',
            'waves' => '<svg viewBox="0 0 220 140" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M52 22C70 16 76 27 86 44C91 53 90 60 80 66L65 75C58 79 56 88 61 94L116 148C123 156 136 157 144 151L170 132C179 125 192 126 200 134L212 146" stroke="currentColor" stroke-width="18" stroke-linecap="round" opacity=".18"/><path d="M151 21C173 28 189 46 194 69" stroke="currentColor" stroke-width="10" stroke-linecap="round" opacity=".28"/><path d="M173 9C199 19 218 40 223 66" stroke="currentColor" stroke-width="10" stroke-linecap="round" opacity=".18"/></svg>',
            'user' => '<svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="32" cy="21" r="11" fill="currentColor"/><path d="M12 52C12 41.5066 20.5066 33 31 33H33C43.4934 33 52 41.5066 52 52V56H12V52Z" fill="currentColor"/></svg>',
            'mobile' => '<svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="18" y="6" width="28" height="52" rx="5" stroke="currentColor" stroke-width="5"/><circle cx="32" cy="47" r="3" fill="currentColor"/></svg>',
            'attachment' => '<svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M39 20L24 35C21.2386 37.7614 21.2386 42.2386 24 45C26.7614 47.7614 31.2386 47.7614 34 45L52 27C56.4183 22.5817 56.4183 15.4183 52 11C47.5817 6.58172 40.4183 6.58172 36 11L16 31C9.37258 37.6274 9.37258 48.3726 16 55C22.6274 61.6274 33.3726 61.6274 40 55L56 39" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'upload' => '<svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M17 50C9.8203 50 4 44.1797 4 37C4 30.7518 8.41018 25.5335 14.2811 24.2831C16.8725 15.5307 24.9621 9 34.5 9C44.4086 9 52.7588 16.0478 55.1854 25.3267C60.2761 27.0959 64 31.9278 64 37.6296C64 44.8328 58.1816 50.6667 50.9984 50.6667H39.5V34H46L32 19L18 34H24.5V50H17Z" fill="currentColor"/></svg>',
            'info' => '<svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="32" cy="32" r="28" fill="currentColor"/><rect x="29" y="27" width="6" height="20" rx="3" fill="white"/><circle cx="32" cy="18" r="4" fill="white"/></svg>',
            'support' => '<svg viewBox="0 0 220 140" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="48" y="10" width="84" height="120" rx="10" stroke="currentColor" stroke-width="8"/><rect x="67" y="28" width="46" height="68" rx="6" stroke="currentColor" stroke-width="6"/><circle cx="90" cy="60" r="12" fill="currentColor"/><path d="M68 96C68 84.9543 76.9543 76 88 76H92C103.046 76 112 84.9543 112 96V102H68V96Z" fill="currentColor"/><path d="M160 48C174.359 48 186 59.6406 186 74C186 88.3594 174.359 100 160 100H150L132 114V48H160Z" fill="currentColor"/></svg>',
            'send' => '<svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M58 8L6 30L26 36L32 58L58 8Z" fill="currentColor"/><path d="M26 36L58 8" stroke="white" stroke-width="4" stroke-linecap="round"/></svg>',
        );

        return $icons[$icon] ?? '';
    }
}
