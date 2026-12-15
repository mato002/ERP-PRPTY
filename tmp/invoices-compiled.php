
Fatal error: Uncaught Illuminate\Contracts\Container\BindingResolutionException: Target [Illuminate\Contracts\View\Factory] is not instantiable. in C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\Container\Container.php:1416
Stack trace:
#0 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\Container\Container.php(1134): Illuminate\Container\Container->notInstantiable('Illuminate\\Cont...')
#1 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\Container\Container.php(936): Illuminate\Container\Container->build('Illuminate\\Cont...')
#2 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\Container\Container.php(864): Illuminate\Container\Container->resolve('Illuminate\\Cont...', Array)
#3 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\View\Compilers\ComponentTagCompiler.php(278): Illuminate\Container\Container->make('Illuminate\\Cont...')
#4 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\View\Compilers\ComponentTagCompiler.php(235): Illuminate\View\Compilers\ComponentTagCompiler->componentClass('property.compac...')
#5 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\View\Compilers\ComponentTagCompiler.php(220): Illuminate\View\Compilers\ComponentTagCompiler->componentString('property.compac...', Array)
#6 [internal function]: Illuminate\View\Compilers\ComponentTagCompiler->{closure:Illuminate\View\Compilers\ComponentTagCompiler::compileSelfClosingTags():215}(Array)
#7 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\View\Compilers\ComponentTagCompiler.php(215): preg_replace_callback('/\n            <...', Object(Closure), '            @__...')
#8 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\View\Compilers\ComponentTagCompiler.php(89): Illuminate\View\Compilers\ComponentTagCompiler->compileSelfClosingTags('            @__...')
#9 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\View\Compilers\ComponentTagCompiler.php(76): Illuminate\View\Compilers\ComponentTagCompiler->compileTags('            @__...')
#10 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\View\Compilers\BladeCompiler.php(456): Illuminate\View\Compilers\ComponentTagCompiler->compile('            @__...')
#11 C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\View\Compilers\BladeCompiler.php(288): Illuminate\View\Compilers\BladeCompiler->compileComponentTags('            @__...')
#12 Command line code(1): Illuminate\View\Compilers\BladeCompiler->compileString('            @__...')
#13 {main}
  thrown in C:\xampp\htdocs\ERP-PRPTY\vendor\laravel\framework\src\Illuminate\Container\Container.php on line 1416
