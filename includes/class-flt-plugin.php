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

        add_action('admin_post_flt_export', array($this, 'handle_export'));
        add_action('admin_post_flt_import', array($this, 'handle_import'));
    }

    public function activate()
    {
        $this->register_post_type();
        $this->register_post_status();

        if (! get_option(self::OPTION_SECRETARIAS)) {
            add_option(
                self::OPTION_SECRETARIAS,
                $this->get_default_secretarias()
            );
        }

        flush_rewrite_rules();
    }

    public function get_default_secretarias()
    {
        return array(
            'Secretaria de Administração e Recursos Humanos',
            'Secretaria de Agricultura e Pecuária',
            'Secretaria de Comunicação e Relações Institucionais',
            'Secretaria de Controle Interno',
            'Secretaria de Desenvolvimento Econômico',
            'Secretaria de Desenvolvimento Social',
            'Secretaria de Educação',
            'Secretaria de Esportes',
            'Secretaria de Finanças',
            'Secretaria de Governo',
            'Secretaria de Lazer, Turismo e Cultura',
            'Secretaria de Meio Ambiente e Defesa Animal',
            'Secretaria de Obras e Serviços Públicos',
            'Secretaria de Planejamento e Desenvolvimento Urbano',
            'Secretaria de Saúde',
            'Secretaria de Segurança Pública e Mobilidade Urbana',
        );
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
            'flt-google-fonts',
            'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap',
            array(),
            null
        );

        wp_register_style(
            'flt-font-awesome',
            'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css',
            array(),
            '6.5.2'
        );

        wp_register_style(
            'flt-frontend',
            FLT_PLUGIN_URL . 'assets/css/frontend.css',
            array('flt-google-fonts', 'flt-font-awesome'),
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
        wp_enqueue_style('flt-google-fonts');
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
                            <div class="flt-field">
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
                            <?php echo $this->render_input('setor', 'Setor / Departamento', 'text', 'Ex.: TI, RH, Protocolo...', false, $form_data); ?>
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
                                        <label class="flt-radio-card flt-radio-card--<?php echo esc_attr($type); ?>">
                                            <input type="radio" name="tipo_solicitacao" value="<?php echo esc_attr($type); ?>" <?php checked($form_data['tipo_solicitacao'], $type); ?> required>
                                            <span class="flt-radio-card__icon flt-radio-card__icon--<?php echo esc_attr($type); ?>">
                                                <i class="fa-solid <?php echo esc_attr($config['icon']); ?>" aria-hidden="true"></i>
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
                                    <div class="flt-field">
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
                                    <?php echo $this->render_input('novo_setor', 'Novo setor / departamento', 'text', 'Setor de destino', false, $form_data); ?>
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

                        <div class="flt-field flt-field--center">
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

        add_submenu_page(
            'edit.php?post_type=' . self::POST_TYPE,
            'Exportar / Importar',
            'Exportar / Importar',
            'manage_options',
            'flt-export-import',
            array($this, 'render_export_import_page')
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
                'default' => $this->get_default_secretarias(),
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

    public function render_export_import_page()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $notice = $this->get_admin_transfer_notice();
        $zip_available = class_exists('ZipArchive');
        ?>
        <div class="wrap">
            <h1>Exportar / Importar dados</h1>
            <p>Exporte ou importe as solicitacoes de linha telefonica, as secretarias e os documentos anexos em um arquivo <code>.zip</code>.</p>

            <?php if ($notice) : ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible">
                    <p><?php echo esc_html($notice['message']); ?></p>
                </div>
            <?php endif; ?>

            <?php if (! $zip_available) : ?>
                <div class="notice notice-error">
                    <p>A extensao PHP <code>ZipArchive</code> nao esta disponivel neste servidor. Ela e necessaria para gerar e ler arquivos <code>.zip</code>.</p>
                </div>
            <?php endif; ?>

            <div style="display:flex; gap:24px; flex-wrap:wrap; align-items:flex-start; margin-top:20px;">
                <div class="card" style="max-width:520px; padding:8px 20px 20px;">
                    <h2>Exportar</h2>
                    <p>Gera um arquivo <code>.zip</code> com todas as solicitacoes, as configuracoes de secretarias e os anexos.</p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('flt_export', 'flt_export_nonce'); ?>
                        <input type="hidden" name="action" value="flt_export">
                        <?php submit_button('Exportar dados (.zip)', 'primary', 'submit', false, $zip_available ? array() : array('disabled' => 'disabled')); ?>
                    </form>
                </div>

                <div class="card" style="max-width:520px; padding:8px 20px 20px;">
                    <h2>Importar</h2>
                    <p>Importa um arquivo <code>.zip</code> exportado por este plugin. Solicitacoes com protocolo ja existente serao ignoradas.</p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                        <?php wp_nonce_field('flt_import', 'flt_import_nonce'); ?>
                        <input type="hidden" name="action" value="flt_import">
                        <p>
                            <label for="flt_import_file"><strong>Arquivo .zip</strong></label><br>
                            <input type="file" id="flt_import_file" name="flt_import_file" accept=".zip,application/zip" <?php echo $zip_available ? '' : 'disabled'; ?> required>
                        </p>
                        <p>
                            <label><input type="checkbox" name="flt_import_secretarias" value="1" checked> Importar secretarias</label><br>
                            <label><input type="checkbox" name="flt_import_requests" value="1" checked> Importar solicitacoes e anexos</label>
                        </p>
                        <?php submit_button('Importar dados', 'secondary', 'submit', false, $zip_available ? array() : array('disabled' => 'disabled')); ?>
                    </form>
                </div>
            </div>

            <p style="margin-top:24px; color:#646970;">Dica: o arquivo exportado inclui o manifest <code>manifest.json</code> e a pasta <code>anexos/</code> com os documentos.</p>
        </div>
        <?php
    }

    private function get_admin_transfer_notice()
    {
        if (empty($_GET['flt_transfer_notice']) || empty($_GET['flt_transfer_type'])) {
            return null;
        }

        $type = sanitize_key(wp_unslash($_GET['flt_transfer_type']));
        $allowed = array('success', 'error', 'warning', 'info');
        if (! in_array($type, $allowed, true)) {
            $type = 'info';
        }

        return array(
            'message' => sanitize_text_field(wp_unslash($_GET['flt_transfer_notice'])),
            'type' => $type,
        );
    }

    private function redirect_transfer_notice($type, $message)
    {
        $url = add_query_arg(
            array(
                'post_type' => self::POST_TYPE,
                'page' => 'flt-export-import',
                'flt_transfer_type' => $type,
                'flt_transfer_notice' => $message,
            ),
            admin_url('edit.php')
        );

        wp_safe_redirect($url);
        exit;
    }

    public function handle_export()
    {
        if (! current_user_can('manage_options')) {
            wp_die('Permissao negada.');
        }

        check_admin_referer('flt_export', 'flt_export_nonce');

        if (! class_exists('ZipArchive')) {
            $this->redirect_transfer_notice('error', 'A extensao ZipArchive nao esta disponivel no servidor.');
        }

        $manifest = $this->build_export_manifest();
        $zip_path = wp_tempnam('flt-export.zip');
        $zip = new ZipArchive();
        $opened = $zip->open($zip_path, ZipArchive::OVERWRITE);

        if (true !== $opened) {
            @unlink($zip_path);
            $this->redirect_transfer_notice('error', 'Nao foi possivel criar o arquivo ZIP.');
        }

        $added = array();
        foreach ($manifest['solicitacoes'] as $item) {
            if (empty($item['anexo_arquivo']) || empty($item['anexo_caminho'])) {
                continue;
            }

            $source = $item['anexo_caminho'];
            $target = 'anexos/' . $item['anexo_arquivo'];
            if (isset($added[$target]) || ! file_exists($source) || ! is_readable($source)) {
                continue;
            }

            $zip->addFile($source, $target);
            $added[$target] = true;
        }

        // Remove caminhos absolutos do manifesto antes de gravar no ZIP.
        $manifest_to_save = $manifest;
        foreach ($manifest_to_save['solicitacoes'] as $index => $item) {
            unset($manifest_to_save['solicitacoes'][$index]['anexo_caminho']);
        }

        $json = wp_json_encode($manifest_to_save, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $json) {
            $zip->close();
            @unlink($zip_path);
            $this->redirect_transfer_notice('error', 'Nao foi possivel gerar o manifesto de exportacao.');
        }

        $zip->addFromString('manifest.json', $json);
        $zip->close();

        $filename = 'flt-export-' . gmdate('Ymd-His') . '.zip';
        if (function_exists('ob_get_level')) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
        }

        nocache_headers();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (string) filesize($zip_path));
        readfile($zip_path);
        @unlink($zip_path);
        exit;
    }

    private function build_export_manifest()
    {
        $statuses = array();
        foreach (array_keys($this->get_status_labels()) as $status) {
            $statuses[] = 'flt_' . $status;
        }

        $posts = get_posts(
            array(
                'post_type' => self::POST_TYPE,
                'post_status' => $statuses,
                'posts_per_page' => -1,
                'orderby' => 'ID',
                'order' => 'ASC',
            )
        );

        $solicitacoes = array();

        foreach ($posts as $post) {
            $attachment_id = (int) get_post_meta($post->ID, '_flt_attachment_id', true);
            $attachment_file = '';
            $attachment_path = '';
            $attachment_name = '';
            $attachment_mime = '';

            if ($attachment_id > 0) {
                $attachment_path = (string) get_attached_file($attachment_id);
                $attachment_name = basename($attachment_path);
                if ($attachment_name !== '' && $attachment_name !== '.' && $attachment_name !== '..') {
                    $attachment_file = $post->ID . '-' . sanitize_file_name($attachment_name);
                }
                $attachment_mime = (string) get_post_mime_type($attachment_id);
            }

            $data = get_post_meta($post->ID, '_flt_data', true);
            if (! is_array($data)) {
                $data = array();
            }

            $solicitacoes[] = array(
                'post_title' => (string) $post->post_title,
                'post_status' => (string) $post->post_status,
                'post_date' => (string) $post->post_date,
                'post_date_gmt' => (string) $post->post_date_gmt,
                'protocol' => (string) get_post_meta($post->ID, '_flt_protocol', true),
                'status' => (string) get_post_meta($post->ID, '_flt_status', true),
                'data' => $data,
                'admin_notes' => (string) get_post_meta($post->ID, '_flt_admin_notes', true),
                'created_by' => (int) get_post_meta($post->ID, '_flt_created_by', true),
                'anexo_arquivo' => $attachment_file,
                'anexo_caminho' => $attachment_path,
                'anexo_mime' => $attachment_mime,
            );
        }

        return array(
            'plugin' => 'formulario-linha-telefonica',
            'format' => 1,
            'exported_at' => gmdate('c'),
            'site_url' => home_url('/'),
            'secretarias' => array_values($this->get_secretarias()),
            'solicitacoes' => $solicitacoes,
        );
    }

    public function handle_import()
    {
        if (! current_user_can('manage_options')) {
            wp_die('Permissao negada.');
        }

        check_admin_referer('flt_import', 'flt_import_nonce');

        if (! class_exists('ZipArchive')) {
            $this->redirect_transfer_notice('error', 'A extensao ZipArchive nao esta disponivel no servidor.');
        }

        if (empty($_FILES['flt_import_file']) || empty($_FILES['flt_import_file']['name'])) {
            $this->redirect_transfer_notice('error', 'Selecione um arquivo .zip para importar.');
        }

        $file = $_FILES['flt_import_file'];
        if (! empty($file['error'])) {
            $this->redirect_transfer_notice('error', 'Falha no upload do arquivo (codigo ' . (int) $file['error'] . ').');
        }

        $checked = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
        $ext = isset($checked['ext']) ? strtolower((string) $checked['ext']) : '';
        $type = isset($checked['type']) ? (string) $checked['type'] : '';
        $name_ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $allowed_types = array('application/zip', 'application/x-zip-compressed', 'multipart/x-zip');
        if ($name_ext !== 'zip' && $ext !== 'zip' && ! in_array($type, $allowed_types, true)) {
            $this->redirect_transfer_notice('error', 'O arquivo deve ser um .zip valido.');
        }

        $temp_dir = trailingslashit(get_temp_dir()) . 'flt-import-' . wp_generate_password(12, false, false);
        if (! wp_mkdir_p($temp_dir)) {
            $this->redirect_transfer_notice('error', 'Nao foi possivel criar o diretorio temporario de importacao.');
        }

        $zip = new ZipArchive();
        $opened = $zip->open($file['tmp_name']);
        if (true !== $opened) {
            $this->cleanup_temp_dir($temp_dir);
            $this->redirect_transfer_notice('error', 'Nao foi possivel abrir o arquivo ZIP.');
        }

        $extract_error = $this->safe_extract_zip($zip, $temp_dir);
        $zip->close();

        if (is_wp_error($extract_error)) {
            $this->cleanup_temp_dir($temp_dir);
            $this->redirect_transfer_notice('error', $extract_error->get_error_message());
        }

        $manifest_path = $this->locate_manifest($temp_dir);
        if ($manifest_path === '') {
            $this->cleanup_temp_dir($temp_dir);
            $this->redirect_transfer_notice('error', 'Arquivo manifest.json nao encontrado no ZIP.');
        }

        $raw = file_get_contents($manifest_path);
        if (false === $raw) {
            $this->cleanup_temp_dir($temp_dir);
            $this->redirect_transfer_notice('error', 'Nao foi possivel ler o manifest.json do ZIP.');
        }

        $manifest = json_decode((string) $raw, true);
        if (! is_array($manifest) || empty($manifest['plugin']) || $manifest['plugin'] !== 'formulario-linha-telefonica') {
            $this->cleanup_temp_dir($temp_dir);
            $this->redirect_transfer_notice('error', 'O manifest.json e invalido ou nao pertence a este plugin.');
        }

        $base_dir = dirname($manifest_path);

        $import_secretarias = ! empty($_POST['flt_import_secretarias']);
        $import_requests = ! empty($_POST['flt_import_requests']);

        $secretarias_imported = 0;
        $imported = 0;
        $skipped = 0;
        $attachments = 0;
        $errors = 0;

        if ($import_secretarias && isset($manifest['secretarias']) && is_array($manifest['secretarias'])) {
            $clean = $this->sanitize_secretarias_option($manifest['secretarias']);
            if (! empty($clean)) {
                update_option(self::OPTION_SECRETARIAS, $clean);
                $secretarias_imported = count($clean);
            }
        }

        if ($import_requests && ! empty($manifest['solicitacoes']) && is_array($manifest['solicitacoes'])) {
            foreach ($manifest['solicitacoes'] as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $protocol = isset($item['protocol']) ? sanitize_text_field((string) $item['protocol']) : '';
                if ($protocol !== '' && $this->protocol_exists($protocol)) {
                    $skipped++;
                    continue;
                }

                $result = $this->import_single_request($item, $base_dir);
                if (is_wp_error($result)) {
                    $errors++;
                    continue;
                }

                $imported++;
                if (! empty($result['attachment_imported'])) {
                    $attachments++;
                }
            }
        }

        $this->cleanup_temp_dir($temp_dir);

        $message = sprintf(
            'Importacao concluida. Solicitacoes importadas: %d. Ignoradas (protocolo ja existente): %d. Anexos importados: %d. Secretarias importadas: %d. Erros: %d.',
            $imported,
            $skipped,
            $attachments,
            $secretarias_imported,
            $errors
        );

        $this->redirect_transfer_notice($errors > 0 ? 'warning' : 'success', $message);
    }

    private function safe_extract_zip(ZipArchive $zip, $dest_dir)
    {
        $dest_real = realpath($dest_dir);
        if ($dest_real === false) {
            return new WP_Error('flt_extract_dest', 'Diretorio temporario invalido.');
        }

        $dest_real = trailingslashit($dest_real);

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false) {
                continue;
            }

            $normalized = str_replace('\\', '/', $name);
            if ($normalized === '' || strpos($normalized, '../') !== false || strpos($normalized, '..\\') !== false) {
                if (substr($normalized, -1) === '/') {
                    continue;
                }
                return new WP_Error('flt_zip_slip', 'O arquivo ZIP contem caminhos invalidos.');
            }

            if (preg_match('#^([a-zA-Z]:)?/#', $normalized) || strpos($normalized, ':') !== false) {
                return new WP_Error('flt_zip_path', 'O arquivo ZIP contem caminhos absolutos invalidos.');
            }

            $target = $dest_real . ltrim($normalized, '/');
            $target_dir = substr($normalized, -1) === '/' ? $target : dirname($target);
            if (! wp_mkdir_p($target_dir)) {
                return new WP_Error('flt_zip_dir', 'Nao foi possivel preparar a extracao do ZIP.');
            }

            $resolved_dir = realpath($target_dir);
            if ($resolved_dir === false || strpos(trailingslashit($resolved_dir), $dest_real) !== 0) {
                return new WP_Error('flt_zip_slip', 'O arquivo ZIP contem caminhos invalidos.');
            }

            if (substr($normalized, -1) === '/') {
                continue;
            }

            $stream = $zip->getStream($name);
            if (! $stream) {
                return new WP_Error('flt_zip_read', 'Nao foi possivel ler um arquivo dentro do ZIP.');
            }

            $out = @fopen($target, 'wb');
            if (! $out) {
                fclose($stream);
                return new WP_Error('flt_zip_write', 'Nao foi possivel extrair um arquivo do ZIP.');
            }

            stream_copy_to_stream($stream, $out);
            fclose($out);
            fclose($stream);
        }

        return true;
    }

    private function locate_manifest($temp_dir)
    {
        $direct = trailingslashit($temp_dir) . 'manifest.json';
        if (file_exists($direct)) {
            return $direct;
        }

        $entries = glob(trailingslashit($temp_dir) . '*', GLOB_NOSORT);
        if (! is_array($entries)) {
            return '';
        }

        foreach ($entries as $entry) {
            if (is_dir($entry)) {
                $candidate = trailingslashit($entry) . 'manifest.json';
                if (file_exists($candidate)) {
                    return $candidate;
                }
            }
        }

        return '';
    }

    private function protocol_exists($protocol)
    {
        $existing = get_posts(
            array(
                'post_type' => self::POST_TYPE,
                'post_status' => 'any',
                'posts_per_page' => 1,
                'fields' => 'ids',
                'meta_key' => '_flt_protocol',
                'meta_value' => $protocol,
            )
        );

        return ! empty($existing);
    }

    private function import_single_request($item, $temp_dir)
    {
        $post_status = isset($item['post_status']) ? sanitize_key((string) $item['post_status']) : 'flt_pendente';
        $allowed_statuses = array_keys($this->get_status_labels());
        $allowed_statuses = array_map(function ($s) { return 'flt_' . $s; }, $allowed_statuses);
        if (! in_array($post_status, $allowed_statuses, true)) {
            $post_status = 'flt_pendente';
        }

        $post_title = isset($item['post_title']) ? sanitize_text_field((string) $item['post_title']) : 'Solicitacao importada';
        $post_date = isset($item['post_date']) ? sanitize_text_field((string) $item['post_date']) : current_time('mysql');
        $post_date_gmt = isset($item['post_date_gmt']) ? sanitize_text_field((string) $item['post_date_gmt']) : get_gmt_from_date($post_date);

        $post_id = wp_insert_post(
            array(
                'post_type' => self::POST_TYPE,
                'post_status' => $post_status,
                'post_title' => $post_title !== '' ? $post_title : 'Solicitacao importada',
                'post_date' => $post_date,
                'post_date_gmt' => $post_date_gmt,
            ),
            true
        );

        if (is_wp_error($post_id)) {
            return $post_id;
        }

        $protocol = isset($item['protocol']) ? sanitize_text_field((string) $item['protocol']) : $this->generate_protocol($post_id);
        $status = isset($item['status']) ? sanitize_key((string) $item['status']) : 'pendente';
        if (! isset($this->get_status_labels()[$status])) {
            $status = 'pendente';
        }

        $data = isset($item['data']) && is_array($item['data']) ? $this->sanitize_imported_data($item['data']) : array();
        $admin_notes = isset($item['admin_notes']) ? sanitize_textarea_field((string) $item['admin_notes']) : '';
        $created_by = isset($item['created_by']) ? (int) $item['created_by'] : 0;

        update_post_meta($post_id, '_flt_protocol', $protocol);
        update_post_meta($post_id, '_flt_data', $data);
        update_post_meta($post_id, '_flt_status', $status);
        update_post_meta($post_id, '_flt_created_by', $created_by);
        update_post_meta($post_id, '_flt_admin_notes', $admin_notes);

        $attachment_imported = false;
        $anexo_arquivo = isset($item['anexo_arquivo']) ? basename((string) $item['anexo_arquivo']) : '';
        if ($anexo_arquivo !== '') {
            $source = trailingslashit($temp_dir) . 'anexos/' . $anexo_arquivo;
            if (file_exists($source) && is_readable($source)) {
                $attachment_id = $this->import_attachment_file($source, $post_id, $anexo_arquivo);
                if (! is_wp_error($attachment_id) && $attachment_id > 0) {
                    update_post_meta($post_id, '_flt_attachment_id', (int) $attachment_id);
                    $attachment_imported = true;
                }
            }
        }

        return array(
            'post_id' => $post_id,
            'attachment_imported' => $attachment_imported,
        );
    }

    private function sanitize_imported_data($data)
    {
        $allowed = array(
            'nome_completo',
            'cargo',
            'matricula',
            'cpf',
            'secretaria',
            'setor',
            'numero_linha',
            'tipo_solicitacao',
            'update_details',
            'novo_nome',
            'novo_cargo',
            'novo_matricula',
            'novo_cpf',
            'nova_secretaria',
            'novo_setor',
            'cancel_reason',
        );

        $clean = array();
        foreach ($allowed as $field) {
            $value = isset($data[$field]) ? (string) $data[$field] : '';
            $clean[$field] = in_array($field, array('update_details', 'cancel_reason'), true)
                ? sanitize_textarea_field($value)
                : sanitize_text_field($value);
        }

        return $clean;
    }

    private function import_attachment_file($source, $post_id, $filename)
    {
        $file_type = wp_check_filetype_and_ext($source, $filename);
        $allowed = array('pdf', 'jpg', 'jpeg', 'png');
        if (empty($file_type['ext']) || ! in_array($file_type['ext'], $allowed, true)) {
            return new WP_Error('flt_import_file_type', 'Tipo de anexo invalido.');
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // media_handle_sideload() espera um array no formato de $_FILES.
        $tmp = wp_tempnam($filename);
        if (! $tmp) {
            return new WP_Error('flt_import_tmp', 'Nao foi possivel preparar o anexo.');
        }

        copy($source, $tmp);

        $file_array = array(
            'name' => sanitize_file_name($filename),
            'tmp_name' => $tmp,
            'error' => 0,
            'size' => filesize($tmp),
        );

        add_filter('upload_dir', array($this, 'filter_upload_dir'));
        $attachment_id = media_handle_sideload($file_array, $post_id);
        remove_filter('upload_dir', array($this, 'filter_upload_dir'));

        if (is_wp_error($attachment_id)) {
            @unlink($tmp);
            return $attachment_id;
        }

        update_post_meta($attachment_id, '_flt_private_upload', 1);

        return (int) $attachment_id;
    }

    private function cleanup_temp_dir($dir)
    {
        if (! is_string($dir) || $dir === '' || ! file_exists($dir)) {
            return;
        }

        $items = @scandir($dir);
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->cleanup_temp_dir($path);
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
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
            'setor',
            'numero_linha',
            'tipo_solicitacao',
            'update_details',
            'novo_nome',
            'novo_cargo',
            'novo_matricula',
            'novo_cpf',
            'nova_secretaria',
            'novo_setor',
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
            'setor' => '',
            'numero_linha' => '',
            'tipo_solicitacao' => '',
            'update_details' => '',
            'novo_nome' => '',
            'novo_cargo' => '',
            'novo_matricula' => '',
            'novo_cpf' => '',
            'nova_secretaria' => '',
            'novo_setor' => '',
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
        $secretarias = get_option(self::OPTION_SECRETARIAS);

        if (! is_array($secretarias) || empty($secretarias)) {
            return $this->get_default_secretarias();
        }

        // Se ainda estiver com a lista antiga inicial de 5 itens sem prefixo 'Secretaria de', atualiza automaticamente
        if (count($secretarias) === 5 && in_array('Tecnologia da Informacao', $secretarias, true)) {
            $default = $this->get_default_secretarias();
            update_option(self::OPTION_SECRETARIAS, $default);
            return $default;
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
            'Setor / Departamento' => $data['setor'] ?? '',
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
            $rows['Novo setor / departamento'] = $data['novo_setor'] ?? '';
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
            'phone' => '<i class="fa-solid fa-phone" aria-hidden="true"></i>',
            'waves' => '<i class="fa-solid fa-signal" aria-hidden="true"></i>',
            'user' => '<i class="fa-solid fa-user-tie" aria-hidden="true"></i>',
            'mobile' => '<i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i>',
            'attachment' => '<i class="fa-solid fa-paperclip" aria-hidden="true"></i>',
            'upload' => '<i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>',
            'info' => '<i class="fa-solid fa-circle-info" aria-hidden="true"></i>',
            'support' => '<i class="fa-solid fa-headset" aria-hidden="true"></i>',
            'send' => '<i class="fa-solid fa-paper-plane" aria-hidden="true"></i>',
        );

        return $icons[$icon] ?? '';
    }
}

