<?php
/**
 * Configuração de Conexão com Banco de Dados - OptiLife AI
 * Arquivo: php/conexao.php
 */

// Configurações do banco de dados
define('DB_HOST', 'localhost');
define('DB_NAME', 'optilife');
define('DB_USER', 'root');
define('DB_PASS', '');

// Configurações de timezone
date_default_timezone_set('America/Sao_Paulo');

// Configurações de charset
ini_set('default_charset', 'UTF-8');

/**
 * Classe de conexão com o banco de dados
 */
class DatabaseConnection {
    private static $instance = null;
    private $pdo;
    
    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ];
            
            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            
        } catch (PDOException $e) {
            throw new Exception("Erro de conexão com o banco de dados: " . $e->getMessage());
        }
    }
    
    /**
     * Obter instância única (Singleton)
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Obter conexão PDO
     */
    public function getConnection() {
        return $this->pdo;
    }
    
    /**
     * Executar query com prepared statement
     */
    public function executeQuery($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            throw new Exception("Erro na execução da query: " . $e->getMessage());
        }
    }
    
    /**
     * Buscar um registro
     */
    public function fetchOne($sql, $params = []) {
        $stmt = $this->executeQuery($sql, $params);
        return $stmt->fetch();
    }
    
    /**
     * Buscar múltiplos registros
     */
    public function fetchAll($sql, $params = []) {
        $stmt = $this->executeQuery($sql, $params);
        return $stmt->fetchAll();
    }
    
    /**
     * Inserir registro
     */
    public function insert($table, $data) {
        $columns = implode(', ', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));
        
        $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";
        
        $stmt = $this->executeQuery($sql, $data);
        return $this->pdo->lastInsertId();
    }
    
    /**
     * Atualizar registro
     */
    public function update($table, $data, $where, $whereParams = []) {
        $setClause = [];
        foreach (array_keys($data) as $column) {
            $setClause[] = "{$column} = :{$column}";
        }
        $setClause = implode(', ', $setClause);
        
        $sql = "UPDATE {$table} SET {$setClause} WHERE {$where}";
        
        $params = array_merge($data, $whereParams);
        $stmt = $this->executeQuery($sql, $params);
        return $stmt->rowCount();
    }
    
    /**
     * Deletar registro
     */
    public function delete($table, $where, $params = []) {
        $sql = "DELETE FROM {$table} WHERE {$where}";
        $stmt = $this->executeQuery($sql, $params);
        return $stmt->rowCount();
    }
    
    /**
     * Verificar se tabela existe
     */
    public function tableExists($tableName) {
        $sql = "SHOW TABLES LIKE :table";
        $result = $this->fetchOne($sql, ['table' => $tableName]);
        return !empty($result);
    }
    
    /**
     * Criar tabelas necessárias para a IA
     */
    public function createAITables() {
        $tables = [
            'usuarios' => "
                CREATE TABLE IF NOT EXISTS usuarios (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    nome VARCHAR(100) NOT NULL,
                    email VARCHAR(100) UNIQUE NOT NULL,
                    senha VARCHAR(255) NOT NULL,
                    localizacao VARCHAR(100),
                    tamanho_familia INT DEFAULT 1,
                    tipo_residencia ENUM('casa', 'apartamento', 'studio') DEFAULT 'casa',
                    preferencias JSON,
                    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    data_atualizacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ",
            
            'consumos' => "
                CREATE TABLE IF NOT EXISTS consumos (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    usuario_id INT NOT NULL,
                    tipo_consumo ENUM('energia', 'agua') NOT NULL,
                    valor_consumo DECIMAL(10,2) NOT NULL,
                    custo DECIMAL(10,2),
                    data_registro DATE NOT NULL,
                    observacoes TEXT,
                    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ",
            
            'conversas_ia' => "
                CREATE TABLE IF NOT EXISTS conversas_ia (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    usuario_id INT,
                    mensagem_usuario TEXT NOT NULL,
                    resposta_ia TEXT NOT NULL,
                    intencao VARCHAR(50),
                    confianca DECIMAL(3,2),
                    data_conversa TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ",
            
            'dicas' => "
                CREATE TABLE IF NOT EXISTS dicas (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    titulo VARCHAR(200) NOT NULL,
                    descricao TEXT NOT NULL,
                    categoria ENUM('energia', 'agua', 'sustentabilidade', 'personalizada') NOT NULL,
                    dificuldade ENUM('facil', 'medio', 'dificil') DEFAULT 'facil',
                    impacto_economia DECIMAL(5,2),
                    impacto_ambiental DECIMAL(5,2),
                    tags JSON,
                    ativa BOOLEAN DEFAULT TRUE,
                    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ",
            
            'metas_usuarios' => "
                CREATE TABLE IF NOT EXISTS metas_usuarios (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    usuario_id INT NOT NULL,
                    tipo_meta ENUM('energia', 'agua', 'geral') NOT NULL,
                    valor_meta DECIMAL(10,2) NOT NULL,
                    valor_atual DECIMAL(10,2) DEFAULT 0,
                    periodo ENUM('diario', 'semanal', 'mensal', 'anual') DEFAULT 'mensal',
                    data_inicio DATE NOT NULL,
                    data_fim DATE,
                    status ENUM('ativa', 'concluida', 'cancelada') DEFAULT 'ativa',
                    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ",
            
            'notificacoes' => "
                CREATE TABLE IF NOT EXISTS notificacoes (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    usuario_id INT NOT NULL,
                    titulo VARCHAR(200) NOT NULL,
                    mensagem TEXT NOT NULL,
                    tipo ENUM('info', 'warning', 'success', 'error') DEFAULT 'info',
                    lida BOOLEAN DEFAULT FALSE,
                    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ",
            
            'relatorios' => "
                CREATE TABLE IF NOT EXISTS relatorios (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    usuario_id INT NOT NULL,
                    tipo_relatorio ENUM('consumo', 'economia', 'sustentabilidade', 'predicao') NOT NULL,
                    dados JSON NOT NULL,
                    arquivo_path VARCHAR(255),
                    data_geracao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ",
            
            'aprendizado_ia' => "
                CREATE TABLE IF NOT EXISTS aprendizado_ia (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    usuario_id INT,
                    acao VARCHAR(100) NOT NULL,
                    contexto JSON,
                    resultado BOOLEAN,
                    feedback_usuario INT,
                    data_aprendizado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            "
        ];
        
        foreach ($tables as $tableName => $sql) {
            if (!$this->tableExists($tableName)) {
                try {
                    $this->executeQuery($sql);
                    echo "Tabela {$tableName} criada com sucesso.\n";
                } catch (Exception $e) {
                    echo "Erro ao criar tabela {$tableName}: " . $e->getMessage() . "\n";
                }
            }
        }
    }
    
    /**
     * Inserir dados iniciais
     */
    public function insertInitialData() {
        // Inserir dicas padrão
        $dicas = [
            [
                'titulo' => 'Lâmpadas LED Inteligentes',
                'descricao' => 'Substitua suas lâmpadas por LEDs inteligentes que podem ser controladas por aplicativo e programadas.',
                'categoria' => 'energia',
                'dificuldade' => 'facil',
                'impacto_economia' => 15.50,
                'impacto_ambiental' => 8.20
            ],
            [
                'titulo' => 'Sistema de Captação de Água',
                'descricao' => 'Instale um sistema simples para captar água da chuva e usar na irrigação do jardim.',
                'categoria' => 'agua',
                'dificuldade' => 'medio',
                'impacto_economia' => 25.00,
                'impacto_ambiental' => 12.50
            ],
            [
                'titulo' => 'Compostagem Doméstica',
                'descricao' => 'Transforme resíduos orgânicos em adubo natural para suas plantas.',
                'categoria' => 'sustentabilidade',
                'dificuldade' => 'facil',
                'impacto_economia' => 5.00,
                'impacto_ambiental' => 15.00
            ],
            [
                'titulo' => 'Desligar Aparelhos em Standby',
                'descricao' => 'Desligue completamente aparelhos eletrônicos quando não estiver usando.',
                'categoria' => 'energia',
                'dificuldade' => 'facil',
                'impacto_economia' => 12.00,
                'impacto_ambiental' => 6.50
            ],
            [
                'titulo' => 'Banhos Mais Curtos',
                'descricao' => 'Reduza o tempo do banho em 2-3 minutos para economizar água.',
                'categoria' => 'agua',
                'dificuldade' => 'facil',
                'impacto_economia' => 18.00,
                'impacto_ambiental' => 9.00
            ]
        ];
        
        foreach ($dicas as $dica) {
            $sql = "INSERT IGNORE INTO dicas (titulo, descricao, categoria, dificuldade, impacto_economia, impacto_ambiental) 
                    VALUES (:titulo, :descricao, :categoria, :dificuldade, :impacto_economia, :impacto_ambiental)";
            $this->executeQuery($sql, $dica);
        }
    }
}

// Função para obter conexão
function getConnection() {
    return DatabaseConnection::getInstance()->getConnection();
}

// Função para obter instância do banco
function getDatabase() {
    return DatabaseConnection::getInstance();
}

// Inicializar banco de dados se necessário
if (php_sapi_name() === 'cli' || isset($_GET['init'])) {
    try {
        $db = getDatabase();
        $db->createAITables();
        $db->insertInitialData();
        echo "Banco de dados inicializado com sucesso!\n";
    } catch (Exception $e) {
        echo "Erro ao inicializar banco: " . $e->getMessage() . "\n";
    }
}
?>