<?php
/**
 * Classe RelatorioService
 * Gerencia geração de relatórios em PDF
 */

class RelatorioService {
    private $db;
    
    public function __construct() {
        $this->db = getDB();
    }
    
    /**
     * Gerar relatório
     */
    public function gerarRelatorio($dados) {
        try {
            // Validar dados obrigatórios
            if (!isset($dados['usuario_id']) || !isset($dados['tipo_relatorio']) || 
                !isset($dados['periodo_inicio']) || !isset($dados['periodo_fim'])) {
                return ['success' => false, 'message' => 'Dados obrigatórios não fornecidos'];
            }
            
            $usuarioId = $dados['usuario_id'];
            $tipoRelatorio = $dados['tipo_relatorio'];
            $periodoInicio = $dados['periodo_inicio'];
            $periodoFim = $dados['periodo_fim'];
            
            // Gerar dados do relatório baseado no tipo
            $dadosRelatorio = $this->gerarDadosRelatorio($usuarioId, $tipoRelatorio, $periodoInicio, $periodoFim);
            
            // Gerar PDF
            $nomeArquivo = $this->gerarPDF($dadosRelatorio, $tipoRelatorio, $periodoInicio, $periodoFim);
            
            // Salvar registro no banco
            $relatorioId = $this->db->insert(
                "INSERT INTO relatorios (usuario_id, tipo_relatorio, periodo_inicio, periodo_fim, 
                                       arquivo_pdf, dados_json) 
                 VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $usuarioId,
                    $tipoRelatorio,
                    $periodoInicio,
                    $periodoFim,
                    $nomeArquivo,
                    json_encode($dadosRelatorio)
                ]
            );
            
            return [
                'success' => true,
                'data' => [
                    'id' => $relatorioId,
                    'arquivo_pdf' => $nomeArquivo,
                    'dados' => $dadosRelatorio
                ]
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Erro ao gerar relatório: ' . $e->getMessage()];
        }
    }
    
    /**
     * Gerar dados do relatório baseado no tipo
     */
    private function gerarDadosRelatorio($usuarioId, $tipo, $periodoInicio, $periodoFim) {
        switch ($tipo) {
            case 'consumo_mensal':
                return $this->gerarDadosConsumoMensal($usuarioId, $periodoInicio, $periodoFim);
                
            case 'economia_anual':
                return $this->gerarDadosEconomiaAnual($usuarioId, $periodoInicio, $periodoFim);
                
            case 'comparativo':
                return $this->gerarDadosComparativo($usuarioId, $periodoInicio, $periodoFim);
                
            case 'sustentabilidade':
                return $this->gerarDadosSustentabilidade($usuarioId, $periodoInicio, $periodoFim);
                
            default:
                throw new Exception('Tipo de relatório não suportado');
        }
    }
    
    /**
     * Gerar dados de consumo mensal
     */
    private function gerarDadosConsumoMensal($usuarioId, $periodoInicio, $periodoFim) {
        // Buscar dados de consumo
        $consumo = $this->db->fetchAll(
            "SELECT 
                DATE_FORMAT(data_leitura, '%Y-%m') as mes,
                tipo_consumo,
                SUM(valor_consumo) as total_consumo,
                SUM(custo) as total_custo,
                AVG(valor_consumo) as media_diaria,
                COUNT(*) as total_leituras
             FROM consumo_dados 
             WHERE usuario_id = ? AND data_leitura BETWEEN ? AND ?
             GROUP BY DATE_FORMAT(data_leitura, '%Y-%m'), tipo_consumo
             ORDER BY mes ASC, tipo_consumo ASC",
            [$usuarioId, $periodoInicio, $periodoFim]
        );
        
        // Buscar dados do usuário
        $usuario = $this->db->fetchOne(
            "SELECT u.nome, u.email, u.tipo_perfil, p.tipo_residencia, p.numero_pessoas_casa, p.area_m2
             FROM usuarios u 
             LEFT JOIN perfis_usuario p ON u.id = p.usuario_id 
             WHERE u.id = ?",
            [$usuarioId]
        );
        
        // Organizar dados por mês
        $dadosPorMes = [];
        foreach ($consumo as $registro) {
            $mes = $registro['mes'];
            if (!isset($dadosPorMes[$mes])) {
                $dadosPorMes[$mes] = [];
            }
            $dadosPorMes[$mes][$registro['tipo_consumo']] = $registro;
        }
        
        return [
            'usuario' => $usuario,
            'periodo' => ['inicio' => $periodoInicio, 'fim' => $periodoFim],
            'consumo_por_mes' => $dadosPorMes,
            'resumo' => $this->calcularResumoConsumo($consumo)
        ];
    }
    
    /**
     * Gerar dados de economia anual
     */
    private function gerarDadosEconomiaAnual($usuarioId, $periodoInicio, $periodoFim) {
        // Buscar metas do usuário
        $metas = $this->db->fetchAll(
            "SELECT * FROM metas_usuario 
             WHERE usuario_id = ? AND data_inicio >= ? AND data_fim <= ?
             ORDER BY data_inicio ASC",
            [$usuarioId, $periodoInicio, $periodoFim]
        );
        
        // Calcular economia por meta
        $economiasPorMeta = [];
        foreach ($metas as $meta) {
            $consumoReal = $this->db->fetchOne(
                "SELECT SUM(valor_consumo) as total 
                 FROM consumo_dados 
                 WHERE usuario_id = ? AND tipo_consumo = ? 
                   AND data_leitura BETWEEN ? AND ?",
                [$usuarioId, $meta['tipo_meta'], $meta['data_inicio'], $meta['data_fim']]
            );
            
            $economiasPorMeta[] = [
                'meta' => $meta,
                'consumo_real' => $consumoReal['total'] ?? 0,
                'economia_absoluta' => max(0, $meta['valor_meta'] - ($consumoReal['total'] ?? 0)),
                'economia_percentual' => $meta['valor_meta'] > 0 ? 
                    (max(0, $meta['valor_meta'] - ($consumoReal['total'] ?? 0)) / $meta['valor_meta']) * 100 : 0
            ];
        }
        
        return [
            'periodo' => ['inicio' => $periodoInicio, 'fim' => $periodoFim],
            'metas' => $economiasPorMeta,
            'economia_total' => array_sum(array_column($economiasPorMeta, 'economia_absoluta'))
        ];
    }
    
    /**
     * Gerar dados comparativos
     */
    private function gerarDadosComparativo($usuarioId, $periodoInicio, $periodoFim) {
        // Comparar com período anterior
        $diasPeriodo = (strtotime($periodoFim) - strtotime($periodoInicio)) / (60 * 60 * 24);
        $periodoAnteriorInicio = date('Y-m-d', strtotime($periodoInicio . " -$diasPeriodo days"));
        $periodoAnteriorFim = date('Y-m-d', strtotime($periodoInicio . " -1 day"));
        
        $consumoAtual = $this->buscarConsumoTotalPorTipo($usuarioId, $periodoInicio, $periodoFim);
        $consumoAnterior = $this->buscarConsumoTotalPorTipo($usuarioId, $periodoAnteriorInicio, $periodoAnteriorFim);
        
        $comparacao = [];
        foreach (['energia', 'agua'] as $tipo) {
            $atual = $consumoAtual[$tipo] ?? 0;
            $anterior = $consumoAnterior[$tipo] ?? 0;
            
            $comparacao[$tipo] = [
                'atual' => $atual,
                'anterior' => $anterior,
                'diferenca_absoluta' => $atual - $anterior,
                'diferenca_percentual' => $anterior > 0 ? (($atual - $anterior) / $anterior) * 100 : 0
            ];
        }
        
        return [
            'periodo_atual' => ['inicio' => $periodoInicio, 'fim' => $periodoFim],
            'periodo_anterior' => ['inicio' => $periodoAnteriorInicio, 'fim' => $periodoAnteriorFim],
            'comparacao' => $comparacao
        ];
    }
    
    /**
     * Gerar dados de sustentabilidade
     */
    private function gerarDadosSustentabilidade($usuarioId, $periodoInicio, $periodoFim) {
        $consumoTotal = $this->buscarConsumoTotalPorTipo($usuarioId, $periodoInicio, $periodoFim);
        
        // Calcular pegada de carbono (estimativas)
        $fatorEmissaoEnergia = 0.0817; // kg CO2/kWh (média Brasil)
        $fatorEmissaoAgua = 0.0005; // kg CO2/litro (estimativa tratamento)
        
        $emissoes = [
            'energia' => ($consumoTotal['energia'] ?? 0) * $fatorEmissaoEnergia,
            'agua' => ($consumoTotal['agua'] ?? 0) * $fatorEmissaoAgua
        ];
        
        $emissaoTotal = array_sum($emissoes);
        
        // Equivalências para contextualizar
        $equivalencias = [
            'arvores_necessarias' => $emissaoTotal / 22, // 1 árvore absorve ~22kg CO2/ano
            'km_carro' => $emissaoTotal / 0.12, // ~0.12kg CO2/km
            'dias_respiracao' => $emissaoTotal / 1 // ~1kg CO2/dia por pessoa
        ];
        
        return [
            'periodo' => ['inicio' => $periodoInicio, 'fim' => $periodoFim],
            'consumo_total' => $consumoTotal,
            'emissoes_co2' => $emissoes,
            'emissao_total_kg' => $emissaoTotal,
            'equivalencias' => $equivalencias,
            'ods_12_contribuicao' => $this->calcularContribuicaoODS12($consumoTotal)
        ];
    }
    
    /**
     * Buscar consumo total por tipo
     */
    private function buscarConsumoTotalPorTipo($usuarioId, $periodoInicio, $periodoFim) {
        $dados = $this->db->fetchAll(
            "SELECT tipo_consumo, SUM(valor_consumo) as total 
             FROM consumo_dados 
             WHERE usuario_id = ? AND data_leitura BETWEEN ? AND ?
             GROUP BY tipo_consumo",
            [$usuarioId, $periodoInicio, $periodoFim]
        );
        
        $resultado = [];
        foreach ($dados as $dado) {
            $resultado[$dado['tipo_consumo']] = $dado['total'];
        }
        
        return $resultado;
    }
    
    /**
     * Calcular resumo de consumo
     */
    private function calcularResumoConsumo($consumo) {
        $resumo = [
            'energia' => ['total' => 0, 'custo' => 0, 'leituras' => 0],
            'agua' => ['total' => 0, 'custo' => 0, 'leituras' => 0]
        ];
        
        foreach ($consumo as $registro) {
            $tipo = $registro['tipo_consumo'];
            $resumo[$tipo]['total'] += $registro['total_consumo'];
            $resumo[$tipo]['custo'] += $registro['total_custo'];
            $resumo[$tipo]['leituras'] += $registro['total_leituras'];
        }
        
        return $resumo;
    }
    
    /**
     * Calcular contribuição para ODS 12
     */
    private function calcularContribuicaoODS12($consumoTotal) {
        // Metas de referência para consumo responsável
        $metasReferencia = [
            'energia' => 300, // kWh/mês por pessoa
            'agua' => 12000 // litros/mês por pessoa
        ];
        
        $contribuicao = [];
        foreach ($metasReferencia as $tipo => $meta) {
            $consumo = $consumoTotal[$tipo] ?? 0;
            $percentualMeta = $meta > 0 ? ($consumo / $meta) * 100 : 0;
            
            $contribuicao[$tipo] = [
                'consumo' => $consumo,
                'meta_referencia' => $meta,
                'percentual_meta' => $percentualMeta,
                'status' => $percentualMeta <= 100 ? 'dentro_meta' : 'acima_meta'
            ];
        }
        
        return $contribuicao;
    }
    
    /**
     * Gerar PDF do relatório
     */
    private function gerarPDF($dados, $tipo, $periodoInicio, $periodoFim) {
        // Criar diretório de relatórios se não existir
        $diretorioRelatorios = '/home/ubuntu/agente_economia_ia/relatorios';
        if (!is_dir($diretorioRelatorios)) {
            mkdir($diretorioRelatorios, 0755, true);
        }
        
        // Nome do arquivo
        $nomeArquivo = "relatorio_{$tipo}_" . date('Y-m-d_H-i-s') . '.pdf';
        $caminhoCompleto = $diretorioRelatorios . '/' . $nomeArquivo;
        
        // Gerar HTML do relatório
        $html = $this->gerarHTMLRelatorio($dados, $tipo, $periodoInicio, $periodoFim);
        
        // Salvar HTML temporário para conversão
        $htmlTemp = $diretorioRelatorios . '/temp_' . uniqid() . '.html';
        file_put_contents($htmlTemp, $html);
        
        // Converter HTML para PDF usando wkhtmltopdf (se disponível) ou salvar como HTML
        if (shell_exec('which wkhtmltopdf')) {
            shell_exec("wkhtmltopdf $htmlTemp $caminhoCompleto");
            unlink($htmlTemp);
        } else {
            // Fallback: salvar como HTML
            $nomeArquivo = str_replace('.pdf', '.html', $nomeArquivo);
            $caminhoCompleto = str_replace('.pdf', '.html', $caminhoCompleto);
            rename($htmlTemp, $caminhoCompleto);
        }
        
        return $nomeArquivo;
    }
    
    /**
     * Gerar HTML do relatório
     */
    private function gerarHTMLRelatorio($dados, $tipo, $periodoInicio, $periodoFim) {
        $html = '<!DOCTYPE html>
        <html lang="pt-BR">
        <head>
            <meta charset="UTF-8">
            <title>Relatório de ' . ucfirst(str_replace('_', ' ', $tipo)) . '</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .header { text-align: center; border-bottom: 2px solid #4CAF50; padding-bottom: 20px; }
                .periodo { background: #f5f5f5; padding: 10px; margin: 20px 0; }
                .secao { margin: 20px 0; }
                .tabela { width: 100%; border-collapse: collapse; margin: 10px 0; }
                .tabela th, .tabela td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                .tabela th { background-color: #4CAF50; color: white; }
                .destaque { background-color: #e8f5e8; }
            </style>
        </head>
        <body>';
        
        $html .= '<div class="header">';
        $html .= '<h1>Agente de IA - Economia de Energia e Água</h1>';
        $html .= '<h2>Relatório de ' . ucfirst(str_replace('_', ' ', $tipo)) . '</h2>';
        $html .= '</div>';
        
        $html .= '<div class="periodo">';
        $html .= '<strong>Período:</strong> ' . date('d/m/Y', strtotime($periodoInicio)) . ' a ' . date('d/m/Y', strtotime($periodoFim));
        $html .= '</div>';
        
        // Conteúdo específico por tipo de relatório
        switch ($tipo) {
            case 'consumo_mensal':
                $html .= $this->gerarHTMLConsumoMensal($dados);
                break;
            case 'economia_anual':
                $html .= $this->gerarHTMLEconomiaAnual($dados);
                break;
            case 'comparativo':
                $html .= $this->gerarHTMLComparativo($dados);
                break;
            case 'sustentabilidade':
                $html .= $this->gerarHTMLSustentabilidade($dados);
                break;
        }
        
        $html .= '<div style="margin-top: 40px; text-align: center; font-size: 12px; color: #666;">';
        $html .= 'Relatório gerado em ' . date('d/m/Y H:i:s') . ' pelo Agente de IA para Economia de Energia e Água';
        $html .= '</div>';
        
        $html .= '</body></html>';
        
        return $html;
    }
    
    /**
     * Gerar HTML para relatório de consumo mensal
     */
    private function gerarHTMLConsumoMensal($dados) {
        $html = '<div class="secao">';
        $html .= '<h3>Dados do Usuário</h3>';
        $html .= '<p><strong>Nome:</strong> ' . $dados['usuario']['nome'] . '</p>';
        $html .= '<p><strong>Tipo de Perfil:</strong> ' . ucfirst($dados['usuario']['tipo_perfil']) . '</p>';
        if ($dados['usuario']['tipo_residencia']) {
            $html .= '<p><strong>Tipo de Residência:</strong> ' . ucfirst($dados['usuario']['tipo_residencia']) . '</p>';
        }
        $html .= '</div>';
        
        $html .= '<div class="secao">';
        $html .= '<h3>Consumo por Mês</h3>';
        $html .= '<table class="tabela">';
        $html .= '<tr><th>Mês</th><th>Tipo</th><th>Consumo Total</th><th>Custo Total</th><th>Média Diária</th></tr>';
        
        foreach ($dados['consumo_por_mes'] as $mes => $tipos) {
            foreach ($tipos as $tipo => $consumo) {
                $html .= '<tr>';
                $html .= '<td>' . date('m/Y', strtotime($mes . '-01')) . '</td>';
                $html .= '<td>' . ucfirst($tipo) . '</td>';
                $html .= '<td>' . number_format($consumo['total_consumo'], 2) . '</td>';
                $html .= '<td>R$ ' . number_format($consumo['total_custo'], 2) . '</td>';
                $html .= '<td>' . number_format($consumo['media_diaria'], 2) . '</td>';
                $html .= '</tr>';
            }
        }
        
        $html .= '</table>';
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Gerar HTML para relatório de economia anual
     */
    private function gerarHTMLEconomiaAnual($dados) {
        $html = '<div class="secao">';
        $html .= '<h3>Metas e Economia Alcançada</h3>';
        $html .= '<table class="tabela">';
        $html .= '<tr><th>Tipo</th><th>Meta</th><th>Consumo Real</th><th>Economia</th><th>% Economia</th></tr>';
        
        foreach ($dados['metas'] as $meta) {
            $html .= '<tr>';
            $html .= '<td>' . ucfirst($meta['meta']['tipo_meta']) . '</td>';
            $html .= '<td>' . number_format($meta['meta']['valor_meta'], 2) . '</td>';
            $html .= '<td>' . number_format($meta['consumo_real'], 2) . '</td>';
            $html .= '<td>' . number_format($meta['economia_absoluta'], 2) . '</td>';
            $html .= '<td>' . number_format($meta['economia_percentual'], 2) . '%</td>';
            $html .= '</tr>';
        }
        
        $html .= '</table>';
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Gerar HTML para relatório comparativo
     */
    private function gerarHTMLComparativo($dados) {
        $html = '<div class="secao">';
        $html .= '<h3>Comparação de Períodos</h3>';
        $html .= '<table class="tabela">';
        $html .= '<tr><th>Tipo</th><th>Período Anterior</th><th>Período Atual</th><th>Diferença</th><th>% Variação</th></tr>';
        
        foreach ($dados['comparacao'] as $tipo => $comp) {
            $classe = $comp['diferenca_percentual'] < 0 ? 'destaque' : '';
            $html .= '<tr class="' . $classe . '">';
            $html .= '<td>' . ucfirst($tipo) . '</td>';
            $html .= '<td>' . number_format($comp['anterior'], 2) . '</td>';
            $html .= '<td>' . number_format($comp['atual'], 2) . '</td>';
            $html .= '<td>' . number_format($comp['diferenca_absoluta'], 2) . '</td>';
            $html .= '<td>' . number_format($comp['diferenca_percentual'], 2) . '%</td>';
            $html .= '</tr>';
        }
        
        $html .= '</table>';
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Gerar HTML para relatório de sustentabilidade
     */
    private function gerarHTMLSustentabilidade($dados) {
        $html = '<div class="secao">';
        $html .= '<h3>Impacto Ambiental</h3>';
        $html .= '<p><strong>Emissão Total de CO2:</strong> ' . number_format($dados['emissao_total_kg'], 2) . ' kg</p>';
        $html .= '<h4>Equivalências:</h4>';
        $html .= '<ul>';
        $html .= '<li>Árvores necessárias para compensar: ' . number_format($dados['equivalencias']['arvores_necessarias'], 1) . '</li>';
        $html .= '<li>Equivale a dirigir: ' . number_format($dados['equivalencias']['km_carro'], 1) . ' km de carro</li>';
        $html .= '</ul>';
        $html .= '</div>';
        
        $html .= '<div class="secao">';
        $html .= '<h3>Contribuição para ODS 12</h3>';
        $html .= '<table class="tabela">';
        $html .= '<tr><th>Tipo</th><th>Seu Consumo</th><th>Meta Referência</th><th>Status</th></tr>';
        
        foreach ($dados['ods_12_contribuicao'] as $tipo => $contrib) {
            $classe = $contrib['status'] === 'dentro_meta' ? 'destaque' : '';
            $html .= '<tr class="' . $classe . '">';
            $html .= '<td>' . ucfirst($tipo) . '</td>';
            $html .= '<td>' . number_format($contrib['consumo'], 2) . '</td>';
            $html .= '<td>' . number_format($contrib['meta_referencia'], 2) . '</td>';
            $html .= '<td>' . ($contrib['status'] === 'dentro_meta' ? 'Dentro da Meta' : 'Acima da Meta') . '</td>';
            $html .= '</tr>';
        }
        
        $html .= '</table>';
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Buscar relatórios por usuário
     */
    public function buscarPorUsuario($usuarioId) {
        return $this->db->fetchAll(
            "SELECT * FROM relatorios 
             WHERE usuario_id = ? 
             ORDER BY data_geracao DESC",
            [$usuarioId]
        );
    }
}
?>

