<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Delivery;
use App\Entity\SiloCheck;
use App\Form\Data\DeliveryData;
use App\Form\Data\SiloCheckData;
use App\Form\DeliveryType;
use App\Form\SiloCheckType;
use App\Monitoring\Charts;
use App\Monitoring\DeliverySummary;
use App\Monitoring\StockEstimator;
use App\Repository\DeliveryRepository;
use App\Repository\SiloCheckRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/deliveries')]
final class DeliveryController extends AbstractController
{
    public function __construct(
        #[Autowire(env: 'TOUCH_TIMEZONE')]
        private readonly string $timezone,
    ) {
    }

    #[Route('', name: 'app_deliveries', methods: ['GET'])]
    public function index(DeliveryRepository $deliveries, SiloCheckRepository $siloChecks, StockEstimator $estimator, Charts $charts): Response
    {
        $list = $deliveries->chronological();

        return $this->render('delivery/index.html.twig', [
            'deliveries' => array_reverse($list),
            'summary' => DeliverySummary::from($list),
            'prices' => [] === $list ? null : $charts->deliveryPrices($list),
            'stock' => $estimator->estimate($list),
            'siloChecks' => array_reverse($siloChecks->chronological()),
        ]);
    }

    #[Route('/silo', name: 'app_silo_check_new', methods: ['GET', 'POST'])]
    public function createSiloCheck(Request $request, EntityManagerInterface $entityManager): Response
    {
        $data = SiloCheckData::on($this->today());
        $form = $this->createForm(SiloCheckType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($data->toSiloCheck());
            $entityManager->flush();
            $this->addFlash('success', 'Contrôle du silo enregistré.');

            return $this->redirectToRoute('app_deliveries', ['_fragment' => 'stock']);
        }

        return $this->render('delivery/silo.html.twig', ['form' => $form]);
    }

    #[Route('/silo/{id}/delete', name: 'app_silo_check_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteSiloCheck(SiloCheck $siloCheck, Request $request, EntityManagerInterface $entityManager): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('delete-silo-check-'.$siloCheck->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'La confirmation a expiré : le contrôle du silo n\'a pas été supprimé, recommencez.');

            return $this->redirectToRoute('app_deliveries', ['_fragment' => 'stock']);
        }

        $entityManager->remove($siloCheck);
        $entityManager->flush();
        $this->addFlash('success', 'Contrôle du silo supprimé.');

        return $this->redirectToRoute('app_deliveries', ['_fragment' => 'stock']);
    }

    #[Route('/new', name: 'app_delivery_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): Response
    {
        return $this->form($request, $entityManager, DeliveryData::on($this->today()), null, 'Nouvelle livraison', 'Livraison ajoutée.');
    }

    #[Route('/{id}/edit', name: 'app_delivery_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Delivery $delivery, Request $request, EntityManagerInterface $entityManager): Response
    {
        return $this->form($request, $entityManager, DeliveryData::from($delivery), $delivery, 'Modifier la livraison', 'Livraison modifiée.');
    }

    #[Route('/{id}/delete', name: 'app_delivery_delete', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function delete(Delivery $delivery, Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('delivery/delete.html.twig', ['delivery' => $delivery, 'expired' => false]);
        }

        if (!$this->isCsrfTokenValid('delete-delivery-'.$delivery->getId(), $request->request->getString('_token'))) {
            return $this->render('delivery/delete.html.twig', ['delivery' => $delivery, 'expired' => true], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $entityManager->remove($delivery);
        $entityManager->flush();
        $this->addFlash('success', 'Livraison supprimée.');

        return $this->redirectToRoute('app_deliveries');
    }

    private function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(new \DateTimeImmutable('now', new \DateTimeZone($this->timezone))->format('Y-m-d'));
    }

    private function form(Request $request, EntityManagerInterface $entityManager, DeliveryData $data, ?Delivery $delivery, string $title, string $confirmation): Response
    {
        $form = $this->createForm(DeliveryType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->persist($delivery instanceof Delivery ? $data->applyTo($delivery) : $data->toDelivery());
                $entityManager->flush();
                $this->addFlash('success', $confirmation);

                return $this->redirectToRoute('app_deliveries');
            } catch (UniqueConstraintViolationException) {
                $form->addError(new FormError('Cette livraison est déjà enregistrée : même date, même masse, même prix et mêmes frais.'));
            }
        }

        return $this->render('delivery/form.html.twig', ['form' => $form, 'title' => $title, 'delivery' => $delivery]);
    }
}
