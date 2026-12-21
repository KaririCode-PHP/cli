<?php

declare(strict_types=1);

use KaririCode\Cli\Enum\GeneratorTarget;
use KaririCode\Cli\Core\Generator\DpoGenerator;
use KaririCode\Cli\Core\Generator\FlowGenerator;
use KaririCode\Cli\Core\Inference\FieldInferenceEngine;
use KaririCode\Cli\ValueObject\GeneratorContext;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;

require __DIR__ . '/vendor/autoload.php';

$context = new GeneratorContext(
    className: 'Registration',
    namespace: 'Demo',
    target: GeneratorTarget::Dpo,
    outputPath: sys_get_temp_dir(),
    fields: (new FieldInferenceEngine())->parseAll('email:string,password:string,cpf:cpf,cnpj:cnpj,username:string,phone:phone,age:int,locale:string,timezone:string,currency:string,color:string,zip_code:string'),
    mapInput: false,
);
$file = tempnam(sys_get_temp_dir(), 'generated-');
try {
    $code = (new DpoGenerator())->generate($context)[0]->content;
    if (str_contains($code, 'MapInput')) {
        throw new RuntimeException('Standalone output contains a console dependency');
    }
    file_put_contents($file, $code);
    require $file;
} finally {
    unlink($file);
}

$inspector = new ReflectionPropertyInspector();
$sanitize = new AttributeSanitizer(new SanitizerEngine(), $inspector, new ReflectionChangeApplier());
$validate = new AttributeValidator(new ValidatorEngine(), $inspector);
$valid = [
    'email' => ' Test@Example.com ',
    'password' => ' 123456 ',
    'cpf' => '529.982.247-25',
    'cnpj' => '04.252.011/0001-10',
    'username' => 'abc',
    'phone' => '(11) 99999-1234',
    'age' => 0,
    'locale' => 'pt_BR',
    'timezone' => 'America/Fortaleza',
    'currency' => 'brl',
    'color' => '#ff00ff',
    'zipCode' => '12345-678',
];
$clean = $sanitize->sanitize(new Demo\Registration(...$valid))->object;
if (!$validate->validate($clean)->isValid || $clean->password !== $valid['password']
    || $clean->email !== 'test@example.com' || $clean->cpf !== '52998224725' || $clean->cnpj !== '04252011000110') {
    throw new RuntimeException('Valid input rejected or altered');
}
foreach (['email' => 'bad', 'password' => '1234567', 'cpf' => '11111111111', 'cnpj' => '00000000000000', 'username' => 'ab', 'phone' => '1', 'age' => 151] as $field => $bad) {
    $input = new Demo\Registration(...array_replace($valid, [$field => $bad]));
    $result = $validate->validate($sanitize->sanitize($input)->object);
    if ($result->isValid || array_column($result->errors, 'field') !== [$field]) {
        throw new RuntimeException("Unexpected validation result for $field");
    }
}
echo "Generated DPO passed normalization and seven rejection cases.\n";

$file = tempnam(sys_get_temp_dir(), 'flow-example-');
if ($file === false) {
    throw new RuntimeException('Could not create the generated flow fixture');
}
try {
    // Execute only the fixture emitted for the fixed fields above.
    file_put_contents($file, '<?php return ' . FlowGenerator::validPayload($context->fields) . ';');
    $sample = require $file;
} finally {
    unlink($file);
}
$normalized = $sanitize->sanitize(new Demo\Registration(...$sample))->object;
$sampleResult = $validate->validate($normalized);
if (!$sampleResult->isValid) {
    throw new RuntimeException('Generated flow sample rejected: ' . implode(', ', array_column($sampleResult->errors, 'field')));
}
echo "Generated flow example payload passed the actual attribute validators.\n";
